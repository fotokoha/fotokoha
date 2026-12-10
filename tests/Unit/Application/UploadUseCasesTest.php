<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Unit\Application;

use Fotokoha\Application\Exception\Conflict;
use Fotokoha\Application\Exception\FileRejected;
use Fotokoha\Application\Exception\NotFound;
use Fotokoha\Application\Exception\StorageFull;
use Fotokoha\Application\Upload\PendingUploadId;
use Fotokoha\Application\UseCase\Upload\CancelUpload;
use Fotokoha\Application\UseCase\Upload\CancelUploadHandler;
use Fotokoha\Application\UseCase\Upload\GetUploadProgress;
use Fotokoha\Application\UseCase\Upload\GetUploadProgressHandler;
use Fotokoha\Application\UseCase\Upload\UploadProgress;
use Fotokoha\Application\UseCase\Uploader\StartedSession;
use Fotokoha\Domain\Event\UploadsNotAccepted;
use Fotokoha\Domain\Shared\ByteSize;
use Fotokoha\Domain\Shared\InvalidValue;
use Fotokoha\Domain\Shared\LimitExceeded;
use Fotokoha\Domain\Shared\LimitScope;
use Fotokoha\Domain\Upload\FileStatus;
use Fotokoha\Domain\Upload\MediaType;

final class UploadUseCasesTest extends ApplicationTestCase
{
    private const UNKNOWN_ID = '99999999-0000-4000-8000-000000000000';

    public function testStoresAFileThatArrivesInOnePiece(): void
    {
        $anna = $this->startSession($this->createEvent());
        $this->clock->set('2026-12-07 18:31');

        $file = $this->upload($anna, 'IMG 4711.JPG', 'picture bytes');

        self::assertSame(FileStatus::Stored, $file->status());
        self::assertSame('IMG 4711.JPG', $file->originalName()->value);
        self::assertSame('IMG_4711.jpg', $file->storedName()->value());
        self::assertSame(13, $file->size()->bytes);
        self::assertSame(hash('sha256', 'picture bytes'), $file->hash()->value);
        self::assertEquals($this->at('2026-12-07 18:31'), $file->uploadedAt());
        self::assertTrue($file->sessionId()->equals($anna->session->id()));
        self::assertSame($file, $this->files->ofId($file->id()));
        self::assertSame([$this->folderOf($anna).'/IMG_4711.jpg'], $this->storage->paths());
        self::assertSame(['IMG_4711.jpg'], $this->manifest->listedIn($this->folderOf($anna)));
        self::assertNotNull($this->thumbnails->find($file->id()));
        self::assertSame([], $this->pendingUploads->all());
        self::assertTrue($this->chunks->isEmpty());
    }

    public function testAnnouncingAndCompletingRunOneAtATimePerEvent(): void
    {
        $event = $this->createEvent();
        $started = $this->startSession($event);

        $this->upload($started, 'IMG_1.jpg');

        $lock = 'event-'.$event->id()->value;
        self::assertSame([$lock, $lock], $this->mutex->keys, 'Once for the limits, once for name and manifest.');
    }

    public function testAssemblesAFileFromSeveralChunks(): void
    {
        $anna = $this->startSession($this->createEvent());
        $uploadId = $this->beginUpload($anna, 'video.mov', 10);
        $this->inspector->willDetect(MediaType::Mov);

        $first = $this->appendChunk($anna, $uploadId, 0, 'abcd');
        $second = $this->appendChunk($anna, $uploadId, 4, 'efgh');

        self::assertSame(4, $first->offset->bytes);
        self::assertSame(10, $first->announcedSize->bytes);
        self::assertNull($first->completedFile);
        self::assertSame(8, $second->offset->bytes);
        self::assertSame([], $this->storage->paths());
        self::assertSame(8, $this->progress($anna, $uploadId)->offset->bytes);

        $file = $this->appendChunk($anna, $uploadId, 8, 'ij')->completedFile;

        self::assertNotNull($file);
        self::assertSame(hash('sha256', 'abcdefghij'), $file->hash()->value);
        self::assertSame('video.mov', $file->storedName()->value());
        self::assertSame(MediaType::Mov, $file->mediaType());
        self::assertNull($this->thumbnails->find($file->id()));
    }

    public function testAnInterruptedClientMustContinueAtTheKnownOffset(): void
    {
        $anna = $this->startSession($this->createEvent());
        $uploadId = $this->beginUpload($anna, 'a.jpg', 10);
        $this->appendChunk($anna, $uploadId, 0, 'abcd');

        foreach ([0, 3, 5] as $wrongOffset) {
            try {
                $this->appendChunk($anna, $uploadId, $wrongOffset, 'efgh');
                self::fail('A chunk at the wrong offset was accepted.');
            } catch (Conflict $exception) {
                self::assertEquals(Conflict::offsetMismatch(4), $exception);
            }
        }

        self::assertSame(4, $this->progress($anna, $uploadId)->offset->bytes);
    }

    public function testTheExtensionFollowsTheDetectedTypeNotTheName(): void
    {
        $anna = $this->startSession($this->createEvent());
        $this->inspector->willDetect(MediaType::Png);

        $file = $this->upload($anna, 'shell.php');

        self::assertSame('shell.png', $file->storedName()->value());
        self::assertSame(MediaType::Png, $file->mediaType());
    }

    public function testRejectsAndRemovesAFileThatIsNoGenuineMediaFile(): void
    {
        $anna = $this->startSession($this->createEvent());
        $this->inspector->willRejectEverything();

        try {
            $this->upload($anna, 'evil.jpg', '<?php system($_GET["c"]);');
            self::fail('A disguised file was accepted.');
        } catch (FileRejected) {
            self::assertSame([], $this->storage->paths());
            self::assertSame([], $this->files->ofSession($anna->session->id()));
            self::assertSame([], $this->pendingUploads->all());
            self::assertTrue($this->chunks->isEmpty());
            self::assertSame(0, $this->manifest->writes());
        }
    }

    public function testDropsAnUploadThatSendsMoreThanAnnounced(): void
    {
        $anna = $this->startSession($this->createEvent());
        $uploadId = $this->beginUpload($anna, 'a.jpg', 5);

        try {
            $this->appendChunk($anna, $uploadId, 0, '123456');
            self::fail('More data than announced was accepted.');
        } catch (Conflict $exception) {
            self::assertEquals(Conflict::sizeMismatch(), $exception);
            self::assertSame([], $this->pendingUploads->all());
            self::assertTrue($this->chunks->isEmpty());
            self::assertSame([], $this->storage->paths());
        }
    }

    public function testNumbersFilesWithTheSameName(): void
    {
        $anna = $this->startSession($this->createEvent());

        $first = $this->upload($anna, 'IMG_1.jpg', 'one');
        $second = $this->upload($anna, 'IMG_1.jpg', 'two');
        $third = $this->upload($anna, 'IMG_1.JPG', 'three');

        self::assertSame('IMG_1.jpg', $first->storedName()->value());
        self::assertSame('IMG_1-2.jpg', $second->storedName()->value());
        self::assertSame('IMG_1-3.jpg', $third->storedName()->value());
        self::assertSame(
            ['IMG_1.jpg', 'IMG_1-2.jpg', 'IMG_1-3.jpg'],
            $this->manifest->listedIn($this->folderOf($anna)),
        );
    }

    public function testEqualNamesOfDifferentUploadersDoNotCollide(): void
    {
        $event = $this->createEvent();
        $anna = $this->startSession($event, 'Anna');
        $ben = $this->startSession($event, 'Ben');

        self::assertSame('IMG_1.jpg', $this->upload($anna, 'IMG_1.jpg')->storedName()->value());
        self::assertSame('IMG_1.jpg', $this->upload($ben, 'IMG_1.jpg')->storedName()->value());
        self::assertCount(2, $this->storage->paths());
    }

    public function testTheManifestNoLongerListsCollectedFiles(): void
    {
        $anna = $this->startSession($this->createEvent());
        $this->upload($anna, 'a.jpg');
        $this->storage->collect($this->folderOf($anna).'/a.jpg');

        $second = $this->upload($anna, 'a.jpg');

        self::assertSame('a.jpg', $second->storedName()->value());
        self::assertSame(['a.jpg'], $this->manifest->listedIn($this->folderOf($anna)));
    }

    public function testAFileMayHaveAtMostTwoGibibytes(): void
    {
        $anna = $this->startSession($this->createEvent());

        $this->beginUpload($anna, 'big.mp4', 2 * self::GIBIBYTE);

        $this->assertLimitExceeded(LimitScope::File, $anna, 'huge.mp4', 2 * self::GIBIBYTE + 1);
    }

    public function testAnEmptyFileIsNotAccepted(): void
    {
        $anna = $this->startSession($this->createEvent());

        $this->expectException(InvalidValue::class);

        $this->beginUpload($anna, 'empty.jpg', 0);
    }

    public function testASessionMayHoldAtMostTenGibibytesIncludingRunningUploads(): void
    {
        $event = $this->createEvent();
        $anna = $this->startSession($event, 'Anna');

        for ($i = 1; $i <= 5; ++$i) {
            $this->beginUpload($anna, \sprintf('video-%d.mp4', $i), 2 * self::GIBIBYTE);
        }

        $this->assertLimitExceeded(LimitScope::Session, $anna, 'one-more.jpg', 1);

        self::assertNotSame('', $this->beginUpload($this->startSession($event, 'Ben'), 'video.mp4', self::GIBIBYTE));
    }

    public function testDeletedFilesFreeTheirShareOfTheEventLimit(): void
    {
        $event = $this->createEvent(totalLimitBytes: 20);
        $anna = $this->startSession($event);
        $file = $this->upload($anna, 'a.jpg', str_repeat('x', 15));

        $this->assertLimitExceeded(LimitScope::Event, $anna, 'b.jpg', 6);

        $file->deleteByUploader($this->clock->now());
        $this->files->save($file);

        self::assertNotSame('', $this->beginUpload($anna, 'b.jpg', 6));
    }

    public function testAllUploadersTogetherStayWithinTheEventLimit(): void
    {
        $event = $this->createEvent(totalLimitBytes: 20);
        $anna = $this->startSession($event, 'Anna');
        $ben = $this->startSession($event, 'Ben');
        $this->upload($anna, 'a.jpg', str_repeat('x', 12));
        $this->beginUpload($ben, 'b.jpg', 8);

        $this->assertLimitExceeded(LimitScope::Event, $anna, 'c.jpg', 1);
    }

    public function testRefusesAnUploadTheServerHasNoSpaceFor(): void
    {
        $anna = $this->startSession($this->createEvent());
        $this->storage->hasFreeSpace(ByteSize::fromBytes(100));

        self::assertNotSame('', $this->beginUpload($anna, 'fits.jpg', 100));

        $this->expectException(StorageFull::class);

        $this->beginUpload($anna, 'too-big.jpg', 101);
    }

    public function testNoUploadStartsOrContinuesAfterTheLinkHasExpired(): void
    {
        $anna = $this->startSession($this->createEvent());
        $uploadId = $this->beginUpload($anna, 'a.jpg', 10);
        $this->clock->set('2026-12-24 00:00');

        $attempts = [
            fn (): string => $this->beginUpload($anna, 'b.jpg', 10),
            fn (): UploadProgress => $this->appendChunk($anna, $uploadId, 0, 'abcd'),
            fn (): UploadProgress => $this->progress($anna, $uploadId),
        ];

        foreach ($attempts as $attempt) {
            try {
                $attempt();
                self::fail('An expired link was still usable.');
            } catch (UploadsNotAccepted $exception) {
                self::assertEquals(UploadsNotAccepted::becauseExpired(), $exception);
            }
        }
    }

    public function testNothingWorksWithoutAValidSessionToken(): void
    {
        $anna = $this->startSession($this->createEvent());
        $stranger = new StartedSession($anna->session, str_repeat('x', 43));

        $this->expectExceptionObject(NotFound::session());

        $this->beginUpload($stranger, 'a.jpg', 10);
    }

    public function testAnUploaderCannotTouchAnotherUploadersUpload(): void
    {
        $event = $this->createEvent();
        $anna = $this->startSession($event, 'Anna');
        $ben = $this->startSession($event, 'Ben');
        $uploadId = $this->beginUpload($anna, 'a.jpg', 10);

        $attempts = [
            function () use ($ben, $uploadId): void {
                $this->appendChunk($ben, $uploadId, 0, 'abcd');
            },
            function () use ($ben, $uploadId): void {
                $this->progress($ben, $uploadId);
            },
            function () use ($ben, $uploadId): void {
                $this->cancel($ben, $uploadId);
            },
            function () use ($anna): void {
                $this->progress($anna, self::UNKNOWN_ID);
            },
            function () use ($anna): void {
                $this->progress($anna, 'not-an-id');
            },
        ];

        foreach ($attempts as $attempt) {
            try {
                $attempt();
                self::fail('A foreign or unknown upload was accessible.');
            } catch (NotFound $exception) {
                self::assertEquals(NotFound::upload(), $exception);
            }
        }

        self::assertSame(0, $this->progress($anna, $uploadId)->offset->bytes);
    }

    public function testACancelledUploadLeavesNothingBehindAndFreesItsShareOfTheLimit(): void
    {
        $event = $this->createEvent(totalLimitBytes: 10);
        $anna = $this->startSession($event);
        $uploadId = $this->beginUpload($anna, 'a.jpg', 10);
        $this->appendChunk($anna, $uploadId, 0, 'abcd');

        // Cancelling also works after the link has expired.
        $this->clock->set('2026-12-24 00:00');
        $this->cancel($anna, $uploadId);

        self::assertSame([], $this->pendingUploads->all());
        self::assertFalse($this->chunks->holds(PendingUploadId::fromString($uploadId)));

        $this->clock->set('2026-12-07 10:00');
        self::assertNotSame('', $this->beginUpload($anna, 'b.jpg', 10));
    }

    private function progress(StartedSession $started, string $uploadId): UploadProgress
    {
        return (new GetUploadProgressHandler($this->access, $this->pendingUploadFinder))(
            new GetUploadProgress($started->sessionToken, $uploadId),
        );
    }

    private function cancel(StartedSession $started, string $uploadId): void
    {
        (new CancelUploadHandler($this->access, $this->pendingUploadFinder, $this->pendingUploads, $this->chunks))(
            new CancelUpload($started->sessionToken, $uploadId),
        );
    }

    private function assertLimitExceeded(LimitScope $scope, StartedSession $started, string $name, int $bytes): void
    {
        try {
            $this->beginUpload($started, $name, $bytes);
            self::fail(\sprintf('The %s limit was not enforced.', $scope->value));
        } catch (LimitExceeded $exception) {
            self::assertSame($scope, $exception->scope);
        }
    }
}
