<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Integration\Manifest;

use Fotokoha\Domain\Event\Event;
use Fotokoha\Domain\Event\EventId;
use Fotokoha\Domain\Event\LinkToken;
use Fotokoha\Domain\Event\RightsDeclaration;
use Fotokoha\Domain\Shared\ByteSize;
use Fotokoha\Domain\Shared\FolderName;
use Fotokoha\Domain\Shared\StorageLimit;
use Fotokoha\Domain\Upload\FileHash;
use Fotokoha\Domain\Upload\MediaType;
use Fotokoha\Domain\Upload\OriginalFileName;
use Fotokoha\Domain\Upload\StoredFileName;
use Fotokoha\Domain\Upload\UploadedFile;
use Fotokoha\Domain\Upload\UploadedFileId;
use Fotokoha\Domain\Uploader\ConsentRecord;
use Fotokoha\Domain\Uploader\DisplayName;
use Fotokoha\Domain\Uploader\SessionTokenHash;
use Fotokoha\Domain\Uploader\UploaderSession;
use Fotokoha\Domain\Uploader\UploaderSessionId;
use Fotokoha\Infrastructure\Manifest\FilesystemManifestWriter;
use Fotokoha\Tests\Support\TemporaryFolder;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

final class FilesystemManifestWriterTest extends KernelTestCase
{
    private string $folder;
    private FilesystemManifestWriter $writer;
    private Event $event;

    protected function setUp(): void
    {
        $storage = TemporaryFolder::fresh('manifest');
        $this->folder = $storage.'/2026-07-04_sommerfest/anna-mueller_7f3a';
        mkdir($this->folder, 0777, true);

        $this->writer = new FilesystemManifestWriter($storage, 'Europe/Berlin', self::getContainer()->get(TranslatorInterface::class));
        $this->event = Event::schedule(
            EventId::fromString(self::uuid(1)),
            'Sommerfest',
            new \DateTimeImmutable('2026-07-04'),
            FolderName::fromString('2026-07-04_sommerfest'),
            LinkToken::fromString(str_repeat('a', 22)),
            new \DateTimeImmutable('2026-07-20 23:59'),
            StorageLimit::of(ByteSize::fromGibibytes(20)),
            RightsDeclaration::initial("The club may use my pictures.\n\n# Not a heading"),
            new \DateTimeImmutable('2026-07-05 09:00'),
        );
    }

    public function testTheReadmeRecordsWhoGaveWhatUnderWhichDeclaration(): void
    {
        $this->writer->write($this->event, $this->session(attribution: true), [$this->file(1, 'IMG_4711.jpg'), $this->file(2, 'IMG_4712.jpg')]);

        $readme = (string) file_get_contents($this->folder.'/README.md');

        self::assertStringStartsWith("# Sommerfest – Anna Müller\n", $readme);
        self::assertStringContainsString('- Veranstaltung: Sommerfest (04.07.2026)', $readme);
        self::assertStringContainsString('- Hochgeladen von: Anna Müller', $readme);
        self::assertStringContainsString('- Namensnennung gewünscht: ja', $readme);
        self::assertStringContainsString('- Rechteerklärung zugestimmt am: 06.07.2026 20:30:00 CEST', $readme);
        self::assertStringContainsString('## Rechteerklärung (Version 1)', $readme);
        self::assertStringContainsString("> The club may use my pictures.\n>\n> \\# Not a heading\n", $readme);
        self::assertStringContainsString('## Dateien (2)', $readme);
        self::assertStringContainsString(
            '| IMG\_4711.jpg | Foto 1.JPG | 1001 | image/jpeg | 06.07.2026 20:31:00 CEST | `'.hash('sha256', 'picture 1').'` |',
            $readme,
        );
    }

    public function testEveryFileGetsASidecarWhenAttributionIsWanted(): void
    {
        $this->writer->write($this->event, $this->session(attribution: true, name: 'Anna <Müller> & Co'), [$this->file(1, 'IMG_4711.jpg')]);

        $xmp = new \DOMDocument();
        self::assertTrue($xmp->loadXML((string) file_get_contents($this->folder.'/IMG_4711.jpg.xmp')));

        $xpath = new \DOMXPath($xmp);
        $xpath->registerNamespace('dc', 'http://purl.org/dc/elements/1.1/');
        $xpath->registerNamespace('photoshop', 'http://ns.adobe.com/photoshop/1.0/');
        $xpath->registerNamespace('rdf', 'http://www.w3.org/1999/02/22-rdf-syntax-ns#');

        self::assertSame('Anna <Müller> & Co', $xpath->evaluate('string(//dc:creator/rdf:Seq/rdf:li)'));
        self::assertSame('Anna <Müller> & Co', $xpath->evaluate('string(//photoshop:Credit)'));
        $rights = $xpath->evaluate('string(//dc:rights/rdf:Alt/rdf:li)');
        self::assertIsString($rights);
        self::assertStringContainsString('Rechteerklärung (Version 1) zur Veranstaltung „Sommerfest“', $rights);
    }

    public function testWithoutAttributionThereAreNoSidecars(): void
    {
        $this->writer->write($this->event, $this->session(attribution: false), [$this->file(1, 'IMG_4711.jpg')]);

        self::assertFileExists($this->folder.'/README.md');
        self::assertStringContainsString('- Namensnennung gewünscht: nein', (string) file_get_contents($this->folder.'/README.md'));
        self::assertSame([], glob($this->folder.'/*.xmp'));
    }

    public function testADeletedFileLeavesTableAndSidecar(): void
    {
        $session = $this->session(attribution: true);
        $this->writer->write($this->event, $session, [$this->file(1, 'IMG_4711.jpg'), $this->file(2, 'IMG_4712.jpg')]);

        $this->writer->write($this->event, $session, [$this->file(2, 'IMG_4712.jpg')]);

        self::assertSame([$this->folder.'/IMG_4712.jpg.xmp'], glob($this->folder.'/*.xmp'));
        self::assertStringNotContainsString('4711', (string) file_get_contents($this->folder.'/README.md'));

        $this->writer->write($this->event, $session, []);
        self::assertStringContainsString('Zurzeit liegt keine Datei in diesem Ordner.', (string) file_get_contents($this->folder.'/README.md'));
    }

    public function testNamesCannotBreakTheTable(): void
    {
        $this->writer->write($this->event, $this->session(attribution: false), [$this->file(1, 'a.jpg', "evil | name\n[link](http://x) <b>.jpg")]);

        self::assertStringContainsString('| a.jpg | evil \| name \[link\](http://x) \<b\>.jpg | 1001 |', (string) file_get_contents($this->folder.'/README.md'));
    }

    public function testAFolderTheAdminTookAwayIsNotBroughtBack(): void
    {
        rmdir($this->folder);

        $this->writer->write($this->event, $this->session(attribution: true), []);

        self::assertDirectoryDoesNotExist($this->folder);
    }

    private function session(bool $attribution, string $name = 'Anna Müller'): UploaderSession
    {
        return UploaderSession::start(
            UploaderSessionId::fromString(self::uuid(100)),
            $this->event->id(),
            DisplayName::fromString($name),
            FolderName::fromString('anna-mueller_7f3a'),
            SessionTokenHash::fromToken(str_repeat('t', 43)),
            $attribution,
            ConsentRecord::to($this->event->rightsDeclaration(), new \DateTimeImmutable('2026-07-06 18:30:00 UTC')),
            new \DateTimeImmutable('2026-07-06 18:30:05 UTC'),
        );
    }

    private function file(int $number, string $storedName, ?string $originalName = null): UploadedFile
    {
        return UploadedFile::record(
            UploadedFileId::fromString(self::uuid(200 + $number)),
            UploaderSessionId::fromString(self::uuid(100)),
            OriginalFileName::fromString($originalName ?? \sprintf('Foto %d.JPG', $number)),
            StoredFileName::fromString($storedName),
            ByteSize::fromBytes(1000 + $number),
            MediaType::Jpeg,
            FileHash::fromHex(hash('sha256', 'picture '.$number)),
            new \DateTimeImmutable('2026-07-06 18:31:00 UTC'),
        );
    }

    private static function uuid(int $number): string
    {
        return \sprintf('00000000-0000-4000-8000-%012x', $number);
    }
}
