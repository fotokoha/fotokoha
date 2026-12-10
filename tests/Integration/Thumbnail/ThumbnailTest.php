<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Integration\Thumbnail;

use Fotokoha\Domain\Upload\MediaType;
use Fotokoha\Domain\Upload\UploadedFileId;
use Fotokoha\Infrastructure\Thumbnail\GdRenderer;
use Fotokoha\Infrastructure\Thumbnail\ImagickRenderer;
use Fotokoha\Infrastructure\Thumbnail\JpegOrientation;
use Fotokoha\Infrastructure\Thumbnail\StoredThumbnailGenerator;
use Fotokoha\Tests\Support\SampleMedia;
use Fotokoha\Tests\Support\TemporaryFolder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ThumbnailTest extends TestCase
{
    private string $folder;
    private StoredThumbnailGenerator $generator;
    private UploadedFileId $id;

    protected function setUp(): void
    {
        $this->folder = TemporaryFolder::fresh('thumbnails-test');
        $this->generator = new StoredThumbnailGenerator($this->folder.'/thumbnails', new GdRenderer(), new ImagickRenderer());
        $this->id = UploadedFileId::fromString('00000000-0000-4000-8000-000000000001');
    }

    #[DataProvider('pictures')]
    public function testAPictureGetsASmallJpegPreview(MediaType $type, string $content): void
    {
        $this->generator->generate($this->id, $this->file($content), $type);

        $preview = $this->generator->find($this->id);
        self::assertNotNull($preview);
        $size = getimagesizefromstring($preview);
        self::assertIsArray($size);
        self::assertSame(\IMAGETYPE_JPEG, $size[2]);
        self::assertLessThanOrEqual(480, max($size[0], $size[1]));
    }

    /**
     * @return iterable<string, array{MediaType, string}>
     */
    public static function pictures(): iterable
    {
        yield 'large jpeg' => [MediaType::Jpeg, SampleMedia::jpeg(2000, 1500)];
        yield 'small jpeg' => [MediaType::Jpeg, SampleMedia::jpeg(40, 30)];
        yield 'png' => [MediaType::Png, SampleMedia::png()];
        yield 'gif' => [MediaType::Gif, SampleMedia::gif()];
        yield 'webp' => [MediaType::Webp, SampleMedia::webp()];
    }

    public function testALargePictureIsScaledToFitKeepingItsShape(): void
    {
        $this->generator->generate($this->id, $this->file(SampleMedia::jpeg(2000, 1000)), MediaType::Jpeg);

        $size = getimagesizefromstring((string) $this->generator->find($this->id));
        self::assertIsArray($size);
        self::assertSame([480, 240], [$size[0], $size[1]]);
    }

    /**
     * @param \Closure(string, int): ?string $render
     */
    #[DataProvider('renderers')]
    public function testAPictureTakenUprightIsShownUpright(\Closure $render): void
    {
        // Orientation 6: the camera was turned, the left edge of the data is the top.
        $preview = $render($this->file(SampleMedia::jpegWithOrientation(6)), 480);

        self::assertNotNull($preview);
        $image = imagecreatefromstring($preview);
        self::assertNotFalse($image);
        self::assertSame([40, 80], [imagesx($image), imagesy($image)]);
        self::assertGreaterThan(150, (imagecolorat($image, 20, 10) >> 16) & 0xFF, 'Red is at the top.');
        self::assertGreaterThan(150, imagecolorat($image, 20, 70) & 0xFF, 'Blue is at the bottom.');
    }

    /**
     * @return iterable<string, array{\Closure(string, int): ?string}>
     */
    public static function renderers(): iterable
    {
        yield 'gd' => [static fn (string $path, int $edge): ?string => (new GdRenderer())->render($path, MediaType::Jpeg, $edge, 90)];

        if (ImagickRenderer::isAvailable()) {
            yield 'imagick' => [static fn (string $path, int $edge): ?string => (new ImagickRenderer())->render($path, MediaType::Jpeg, $edge, 90)];
        }
    }

    public function testGdSkipsPicturesThatWouldNotFitIntoMemory(): void
    {
        // Claims 40000 x 40000 pixels in its header.
        $huge = SampleMedia::jpeg(16, 16);
        $position = (int) strpos($huge, "\xFF\xC0");
        $huge = substr_replace($huge, pack('nn', 40000, 40000), $position + 5, 4);

        $before = \ini_get('memory_limit');
        ini_set('memory_limit', '256M');

        try {
            self::assertNull((new GdRenderer())->render($this->file($huge), MediaType::Jpeg, 480, 80));
        } finally {
            ini_set('memory_limit', $before);
        }
    }

    public function testHeicGetsAPreviewWhereImagickCanReadIt(): void
    {
        $imagick = new ImagickRenderer();

        if (!$imagick->supports(MediaType::Heic)) {
            self::markTestSkipped('This ImageMagick cannot read HEIC.');
        }

        try {
            $picture = new \Imagick();
            $picture->newImage(64, 48, 'teal');
            $picture->setImageFormat('heic');
            $heic = $picture->getImageBlob();
        } catch (\ImagickException) {
            self::markTestSkipped('This ImageMagick cannot write a HEIC sample.');
        }

        $this->generator->generate($this->id, $this->file($heic), MediaType::Heic);

        self::assertNotNull($this->generator->find($this->id));
    }

    public function testVideosAndBrokenPicturesSimplyHaveNoPreview(): void
    {
        $this->generator->generate($this->id, $this->file(SampleMedia::mp4()), MediaType::Mp4);
        self::assertNull($this->generator->find($this->id));

        $this->generator->generate($this->id, $this->file('not a picture at all'), MediaType::Jpeg);
        self::assertNull($this->generator->find($this->id));

        $this->generator->generate($this->id, $this->file(SampleMedia::heic()), MediaType::Heic);
        self::assertNull($this->generator->find($this->id), 'A HEIC shell without picture data.');
    }

    public function testAPreviewCanBeRemoved(): void
    {
        $this->generator->generate($this->id, $this->file(SampleMedia::jpeg()), MediaType::Jpeg);
        $this->generator->remove($this->id);
        $this->generator->remove($this->id);

        self::assertNull($this->generator->find($this->id));
        self::assertStringContainsString('Require all denied', (string) file_get_contents($this->folder.'/thumbnails/.htaccess'));
    }

    public function testTheOrientationIsReadWithoutTheExifExtension(): void
    {
        self::assertSame(1, JpegOrientation::of($this->file(SampleMedia::jpeg())));
        self::assertSame(6, JpegOrientation::of($this->file(SampleMedia::jpegWithOrientation(6))));
        self::assertSame(3, JpegOrientation::of($this->file(SampleMedia::jpegWithOrientation(3))));
        self::assertSame(1, JpegOrientation::of($this->file(SampleMedia::png())));
        self::assertSame(1, JpegOrientation::of($this->file("\xFF\xD8\xFF\xE1\x00\x08Exif\0\0")));
    }

    private function file(string $content): string
    {
        file_put_contents($this->folder.'/source', $content);

        return $this->folder.'/source';
    }
}
