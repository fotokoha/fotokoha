<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Unit\Application;

use Fotokoha\Application\Exception\NotFound;
use Fotokoha\Application\UseCase\Uploader\DeleteOwnFile;
use Fotokoha\Application\UseCase\Uploader\DeleteOwnFileHandler;
use Fotokoha\Application\UseCase\Uploader\GetOwnThumbnail;
use Fotokoha\Application\UseCase\Uploader\GetOwnThumbnailHandler;
use Fotokoha\Application\UseCase\Uploader\ListOwnFiles;
use Fotokoha\Application\UseCase\Uploader\ListOwnFilesHandler;
use Fotokoha\Application\UseCase\Uploader\StartedSession;
use Fotokoha\Domain\Event\UploadsNotAccepted;
use Fotokoha\Domain\Upload\FileStatus;
use Fotokoha\Domain\Upload\MediaType;
use Fotokoha\Domain\Upload\UploadedFile;

final class OwnFilesUseCasesTest extends ApplicationTestCase
{
    public function testAnUploaderSeesOnlyTheirOwnFiles(): void
    {
        $event = $this->createEvent();
        $anna = $this->startSession($event, 'Anna');
        $ben = $this->startSession($event, 'Ben');
        $this->upload($anna, 'a.jpg');
        $this->upload($anna, 'b.jpg');
        $this->upload($ben, 'c.jpg');

        self::assertSame(['a.jpg', 'b.jpg'], $this->namesOf($this->listFor($anna)));
        self::assertSame(['c.jpg'], $this->namesOf($this->listFor($ben)));
    }

    public function testFilesTheAdminHasCollectedDisappearFromTheList(): void
    {
        $anna = $this->startSession($this->createEvent());
        $collected = $this->upload($anna, 'a.jpg');
        $this->upload($anna, 'b.jpg');
        $this->clock->set('2026-12-10 08:00');

        $this->storage->collect($this->folderOf($anna).'/a.jpg');

        self::assertSame(['b.jpg'], $this->namesOf($this->listFor($anna)));
        self::assertSame(FileStatus::Collected, $collected->status());
        self::assertEquals($this->at('2026-12-10 08:00'), $collected->statusChangedAt());
        self::assertNull($this->thumbnails->find($collected->id()));
    }

    public function testDeletesAnOwnFileEverywhere(): void
    {
        $anna = $this->startSession($this->createEvent());
        $deleted = $this->upload($anna, 'a.jpg');
        $this->upload($anna, 'b.jpg');
        $this->clock->set('2026-12-07 19:00');

        $this->delete($anna, $deleted->id()->value);

        self::assertSame(FileStatus::DeletedByUploader, $deleted->status());
        self::assertEquals($this->at('2026-12-07 19:00'), $deleted->statusChangedAt());
        self::assertSame([$this->folderOf($anna).'/b.jpg'], $this->storage->paths());
        self::assertSame(['b.jpg'], $this->manifest->listedIn($this->folderOf($anna)));
        self::assertSame(['b.jpg'], $this->namesOf($this->listFor($anna)));
        self::assertNull($this->thumbnails->find($deleted->id()));
        self::assertSame(1, $this->thumbnails->count());
    }

    public function testDeletingTheLastFileLeavesAnEmptyManifest(): void
    {
        $anna = $this->startSession($this->createEvent());
        $file = $this->upload($anna, 'a.jpg');

        $this->delete($anna, $file->id()->value);

        self::assertSame([], $this->manifest->listedIn($this->folderOf($anna)));
    }

    public function testAnUploaderCannotDeleteForeignUnknownOrGoneFiles(): void
    {
        $event = $this->createEvent();
        $anna = $this->startSession($event, 'Anna');
        $ben = $this->startSession($event, 'Ben');
        $foreign = $this->upload($ben, 'c.jpg');
        $deleted = $this->upload($anna, 'a.jpg');
        $collected = $this->upload($anna, 'b.jpg');
        $this->delete($anna, $deleted->id()->value);
        $this->storage->collect($this->folderOf($anna).'/b.jpg');

        $fileIds = [
            $foreign->id()->value,
            $deleted->id()->value,
            $collected->id()->value,
            '99999999-0000-4000-8000-000000000000',
            'not-an-id',
        ];

        foreach ($fileIds as $fileId) {
            try {
                $this->delete($anna, $fileId);
                self::fail('A file that is not a visible own file was deleted.');
            } catch (NotFound $exception) {
                self::assertEquals(NotFound::file(), $exception);
            }
        }

        self::assertSame(FileStatus::Stored, $foreign->status());
        self::assertSame(FileStatus::Collected, $collected->status());
        self::assertSame([$this->folderOf($ben).'/c.jpg'], $this->storage->paths());
    }

    public function testServesThePreviewOfAnOwnImage(): void
    {
        $anna = $this->startSession($this->createEvent());
        $image = $this->upload($anna, 'a.jpg');
        $this->inspector->willDetect(MediaType::Mp4);
        $video = $this->upload($anna, 'v.mp4');

        self::assertNotNull($this->thumbnailFor($anna, $image->id()->value));
        self::assertNull($this->thumbnailFor($anna, $video->id()->value));
    }

    public function testNeverServesThePreviewOfAForeignOrGoneFile(): void
    {
        $event = $this->createEvent();
        $anna = $this->startSession($event, 'Anna');
        $ben = $this->startSession($event, 'Ben');
        $foreign = $this->upload($ben, 'c.jpg');
        $deleted = $this->upload($anna, 'a.jpg');
        $this->delete($anna, $deleted->id()->value);

        foreach ([$foreign->id()->value, $deleted->id()->value, 'not-an-id'] as $fileId) {
            try {
                $this->thumbnailFor($anna, $fileId);
                self::fail('A preview was served that the uploader must not see.');
            } catch (NotFound $exception) {
                self::assertEquals(NotFound::file(), $exception);
            }
        }
    }

    public function testOwnFilesAreOutOfReachOnceTheLinkHasExpired(): void
    {
        $anna = $this->startSession($this->createEvent());
        $file = $this->upload($anna, 'a.jpg');
        $fileId = $file->id()->value;
        $this->clock->set('2026-12-24 00:00');

        $attempts = [
            function () use ($anna): void {
                $this->listFor($anna);
            },
            function () use ($anna, $fileId): void {
                $this->delete($anna, $fileId);
            },
            function () use ($anna, $fileId): void {
                $this->thumbnailFor($anna, $fileId);
            },
        ];

        foreach ($attempts as $attempt) {
            try {
                $attempt();
                self::fail('An expired link still gave access to files.');
            } catch (UploadsNotAccepted $exception) {
                self::assertEquals(UploadsNotAccepted::becauseExpired(), $exception);
            }
        }

        self::assertSame(FileStatus::Stored, $file->status());
        self::assertSame([$this->folderOf($anna).'/a.jpg'], $this->storage->paths());
    }

    public function testAnUnknownSessionTokenGivesNoAccess(): void
    {
        $anna = $this->startSession($this->createEvent());
        $this->upload($anna, 'a.jpg');

        $this->expectExceptionObject(NotFound::session());

        $this->listFor(new StartedSession($anna->session, str_repeat('x', 43)));
    }

    /**
     * @return list<UploadedFile>
     */
    private function listFor(StartedSession $started): array
    {
        return (new ListOwnFilesHandler($this->access, $this->files, $this->collectionDetector))(
            new ListOwnFiles($started->sessionToken),
        );
    }

    private function delete(StartedSession $started, string $fileId): void
    {
        (new DeleteOwnFileHandler(
            $this->access,
            $this->files,
            $this->collectionDetector,
            $this->storage,
            $this->thumbnails,
            $this->manifest,
            $this->clock,
            $this->mutex,
        ))(new DeleteOwnFile($started->sessionToken, $fileId));
    }

    private function thumbnailFor(StartedSession $started, string $fileId): ?string
    {
        return (new GetOwnThumbnailHandler($this->access, $this->files, $this->thumbnails))(
            new GetOwnThumbnail($started->sessionToken, $fileId),
        );
    }

    /**
     * @param list<UploadedFile> $files
     *
     * @return list<string>
     */
    private function namesOf(array $files): array
    {
        return array_map(static fn (UploadedFile $file): string => $file->storedName()->value(), $files);
    }
}
