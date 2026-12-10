<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Integration\Storage;

use Fotokoha\Application\Port\StorageLocation;
use Fotokoha\Domain\Shared\FolderName;
use Fotokoha\Domain\Upload\StoredFileName;
use Fotokoha\Infrastructure\Storage\LocalFileStorage;
use Fotokoha\Tests\Support\TemporaryFolder;
use PHPUnit\Framework\TestCase;

final class LocalFileStorageTest extends TestCase
{
    private string $folder;
    private LocalFileStorage $storage;
    private StorageLocation $location;

    protected function setUp(): void
    {
        $this->folder = TemporaryFolder::fresh('local-storage');
        $this->storage = new LocalFileStorage($this->folder.'/storage');
        $this->location = new StorageLocation(
            FolderName::fromString('2026-07-04_sommerfest'),
            FolderName::fromString('anna-mueller_7f3a'),
            StoredFileName::fromString('img_1.jpg'),
        );
    }

    public function testAFileIsMovedIntoEventAndUploaderFolderUnchanged(): void
    {
        $content = random_bytes(5000);
        file_put_contents($this->folder.'/incoming', $content);

        $this->storage->moveIn($this->folder.'/incoming', $this->location);

        self::assertSame($content, file_get_contents($this->folder.'/storage/2026-07-04_sommerfest/anna-mueller_7f3a/img_1.jpg'));
        self::assertFileDoesNotExist($this->folder.'/incoming');
        self::assertTrue($this->storage->exists($this->location));
    }

    public function testAnExistingFileIsNeverOverwritten(): void
    {
        file_put_contents($this->folder.'/first', 'first');
        file_put_contents($this->folder.'/second', 'second');
        $this->storage->moveIn($this->folder.'/first', $this->location);

        try {
            $this->storage->moveIn($this->folder.'/second', $this->location);
            self::fail('The second file must be refused.');
        } catch (\RuntimeException) {
            self::assertSame('first', file_get_contents($this->folder.'/storage/'.$this->location->path()));
        }
    }

    public function testAFileTakenAwayByFtpNoLongerExists(): void
    {
        file_put_contents($this->folder.'/incoming', 'data');
        $this->storage->moveIn($this->folder.'/incoming', $this->location);

        unlink($this->folder.'/storage/'.$this->location->path());

        self::assertFalse($this->storage->exists($this->location));
    }

    public function testDeletingIsQuietAboutMissingFiles(): void
    {
        file_put_contents($this->folder.'/incoming', 'data');
        $this->storage->moveIn($this->folder.'/incoming', $this->location);

        $this->storage->delete($this->location);
        $this->storage->delete($this->location);

        self::assertFalse($this->storage->exists($this->location));
    }

    public function testTheStorageRefusesWebAccessAndKnowsItsFreeSpace(): void
    {
        $free = $this->storage->freeSpace();

        self::assertNotNull($free);
        self::assertGreaterThan(0, $free->bytes);
        self::assertStringContainsString('Require all denied', (string) file_get_contents($this->folder.'/storage/.htaccess'));
    }
}
