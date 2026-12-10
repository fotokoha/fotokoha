<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Integration\Inspection;

use Fotokoha\Domain\Upload\MediaType;
use Fotokoha\Infrastructure\Inspection\ContentFileInspector;
use Fotokoha\Tests\Support\SampleMedia;
use Fotokoha\Tests\Support\TemporaryFolder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ContentFileInspectorTest extends TestCase
{
    private const ALL = ['image/jpeg', 'image/png', 'image/heic', 'image/heif', 'image/webp', 'image/gif', 'video/mp4', 'video/quicktime'];

    private string $folder;

    protected function setUp(): void
    {
        $this->folder = TemporaryFolder::fresh('inspector');
    }

    #[DataProvider('genuineFiles')]
    public function testGenuineFilesAreRecognisedByContent(MediaType $expected, string $content): void
    {
        self::assertSame($expected, $this->inspect($content));
    }

    /**
     * @return iterable<string, array{MediaType, string}>
     */
    public static function genuineFiles(): iterable
    {
        yield 'jpeg' => [MediaType::Jpeg, SampleMedia::jpeg()];
        yield 'png' => [MediaType::Png, SampleMedia::png()];
        yield 'gif' => [MediaType::Gif, SampleMedia::gif()];
        yield 'webp' => [MediaType::Webp, SampleMedia::webp()];
        yield 'mp4' => [MediaType::Mp4, SampleMedia::mp4()];
        yield 'mov' => [MediaType::Mov, SampleMedia::mov()];
        yield 'heic' => [MediaType::Heic, SampleMedia::heic()];
        yield 'heif' => [MediaType::Heif, SampleMedia::heif()];
        yield 'old quicktime without ftyp' => [
            MediaType::Mov,
            SampleMedia::box('mdat', str_repeat('Z', 64)).SampleMedia::box('moov', SampleMedia::box('mvhd', str_repeat("\0", 100))),
        ];
        yield 'mp4 with a 64 bit box size' => [
            MediaType::Mp4,
            SampleMedia::box('ftyp', "mp42\0\0\0\0mp42isom")
                .SampleMedia::box('moov', SampleMedia::box('mvhd', str_repeat("\0", 100)))
                .pack('N', 1).'mdat'.pack('J', 16 + 64).str_repeat('Z', 64),
        ];
    }

    #[DataProvider('unacceptableFiles')]
    public function testEverythingElseIsRejected(string $content): void
    {
        self::assertNull($this->inspect($content));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unacceptableFiles(): iterable
    {
        yield 'empty' => [''];
        yield 'php script' => ["<?php system(\$_GET['c']); ?>\n".str_repeat(' ', 50)];
        yield 'php script behind a jpeg signature' => ["\xFF\xD8\xFF\xE0<?php system(\$_GET['c']); ?>".str_repeat(' ', 50)];
        yield 'truncated jpeg' => [substr(SampleMedia::jpeg(), 0, 12)];
        yield 'png signature only' => ["\x89PNG\r\n\x1A\n".str_repeat("\0", 40)];
        yield 'gif signature only' => ['GIF89a'.str_repeat("\0", 2).'<script>alert(1)</script>'];
        yield 'riff that is a wave file' => ['RIFF'.pack('V', 36).'WAVEfmt '.str_repeat("\0", 40)];
        yield 'svg' => ['<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'];
        yield 'html' => ['<!DOCTYPE html><html><body><script>alert(1)</script></body></html>'];
        yield 'pdf' => ["%PDF-1.7\n".str_repeat('x', 60)];
        yield 'zip' => ["PK\x03\x04".str_repeat("\0", 60)];
        yield 'windows program' => ["MZ\x90\0".str_repeat("\0", 60)];
        yield 'video header without the video' => [SampleMedia::box('ftyp', "isom\0\0\2\0isomiso2mp41").str_repeat('Z', 80)];
        yield 'video without movie header' => [SampleMedia::box('ftyp', "isom\0\0\2\0isom").SampleMedia::box('mdat', str_repeat('Z', 64))];
        yield 'video with a box reaching past the end' => [
            SampleMedia::box('ftyp', "isom\0\0\2\0isom").SampleMedia::box('moov', 'x').pack('N', 9999).'mdat'.str_repeat('Z', 20),
        ];
        yield 'video with data after the last box' => [SampleMedia::mp4().'<?php evil(); ?>'];
        yield 'audio only brand' => [
            SampleMedia::box('ftyp', "M4B \0\0\0\0M4B ").SampleMedia::box('moov', 'xxxx').SampleMedia::box('mdat', 'xxxx'),
        ];
        yield 'avif is not on the list' => [
            SampleMedia::box('ftyp', "avif\0\0\0\0avifmiaf").SampleMedia::box('meta', str_repeat("\0", 20)).SampleMedia::box('mdat', 'xxxx'),
        ];
    }

    public function testTheFileNameIsNeverTrusted(): void
    {
        file_put_contents($this->folder.'/holiday.jpg', '<?php echo "not a picture";'.str_repeat(' ', 20));
        file_put_contents($this->folder.'/notes.txt', SampleMedia::jpeg());

        $inspector = new ContentFileInspector(self::ALL);

        self::assertNull($inspector->inspect($this->folder.'/holiday.jpg'));
        self::assertSame(MediaType::Jpeg, $inspector->inspect($this->folder.'/notes.txt'));
    }

    public function testOnlyConfiguredFormatsAreAccepted(): void
    {
        file_put_contents($this->folder.'/file', SampleMedia::gif());

        self::assertNull((new ContentFileInspector(['image/jpeg', 'video/mp4']))->inspect($this->folder.'/file'));
    }

    private function inspect(string $content): ?MediaType
    {
        file_put_contents($this->folder.'/file', $content);

        return (new ContentFileInspector(self::ALL))->inspect($this->folder.'/file');
    }
}
