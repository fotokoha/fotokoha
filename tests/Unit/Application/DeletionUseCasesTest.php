<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Unit\Application;

use Fotokoha\Application\Exception\Conflict;
use Fotokoha\Application\Exception\NotFound;
use Fotokoha\Application\Service\UploaderRecordEraser;
use Fotokoha\Application\UseCase\Event\CloseEvent;
use Fotokoha\Application\UseCase\Event\CloseEventHandler;
use Fotokoha\Application\UseCase\Event\DeleteEvent;
use Fotokoha\Application\UseCase\Event\DeleteEventHandler;
use Fotokoha\Application\UseCase\Event\ListUploadersHandler;
use Fotokoha\Application\UseCase\Event\RemoveUploader;
use Fotokoha\Application\UseCase\Event\RemoveUploaderHandler;
use Fotokoha\Application\UseCase\Uploader\StartedSession;
use Fotokoha\Domain\Event\Event;

final class DeletionUseCasesTest extends ApplicationTestCase
{
    private const UNKNOWN_ID = '99999999-0000-4000-8000-000000000000';

    public function testTheUploadersOfAnEventAreListedWithTheirNumbers(): void
    {
        $event = $this->createEvent();
        $anna = $this->startSession($event);
        $this->startSession($event, 'Ben');
        $this->upload($anna, 'a.jpg');
        $collected = $this->upload($anna, 'b.jpg');
        $this->storage->collect($this->folderOf($anna).'/'.$collected->storedName()->value());

        $uploaders = $this->listUploaders($event);

        self::assertSame(['Anna Müller', 'Ben'], array_map(static fn ($uploader): string => $uploader->session->displayName()->value, $uploaders));
        self::assertSame([1, 1], [$uploaders[0]->storedFiles, $uploaders[0]->collectedFiles]);
        self::assertSame([0, 0], [$uploaders[1]->storedFiles, $uploaders[1]->collectedFiles]);
    }

    public function testAnUploaderIsForgottenOnceTheFilesAreCollected(): void
    {
        $event = $this->createEvent();
        $anna = $this->startSession($event);
        $ben = $this->startSession($event, 'Ben');
        $file = $this->upload($anna, 'a.jpg');
        $unfinished = $this->beginUpload($anna, 'b.jpg', 100);
        $this->upload($ben, 'c.jpg');
        $this->storage->collect($this->folderOf($anna).'/'.$file->storedName()->value());

        $this->removeUploader($event, $anna);

        self::assertNull($this->sessions->ofId($anna->session->id()));
        self::assertSame([], $this->files->ofSession($anna->session->id()));
        self::assertNull($this->pendingUploads->ofId(\Fotokoha\Application\Upload\PendingUploadId::fromString($unfinished)));
        self::assertSame(1, $this->thumbnails->count(), 'Only the preview of the other uploader is left.');
        self::assertCount(1, $this->files->ofSession($ben->session->id()));
        self::assertContains('event-'.$event->id()->value, $this->mutex->keys);
    }

    public function testAnUploaderWithFilesStillWaitingStays(): void
    {
        $event = $this->createEvent();
        $anna = $this->startSession($event);
        $this->upload($anna, 'a.jpg');

        try {
            $this->removeUploader($event, $anna);
            self::fail('The record was deleted although a file is waiting.');
        } catch (Conflict $error) {
            self::assertEquals(Conflict::filesWaiting(), $error);
        }

        self::assertNotNull($this->sessions->ofId($anna->session->id()));
        self::assertCount(1, $this->storage->paths(), 'The storage target is never touched.');
    }

    public function testAnUploaderOfAnotherEventIsNotFound(): void
    {
        $event = $this->createEvent();
        $other = $this->createEvent('2026-12-06_winterfest', title: 'Winterfest');
        $anna = $this->startSession($event);

        $this->expectExceptionObject(NotFound::session());

        $this->removeUploader($other, $anna);
    }

    public function testAnEventIsDeletedWithEverythingRecorded(): void
    {
        $event = $this->createEvent();
        $anna = $this->startSession($event);
        $file = $this->upload($anna, 'a.jpg');
        $this->startSession($event, 'Ben');
        $this->storage->collect($this->folderOf($anna).'/'.$file->storedName()->value());
        (new CloseEventHandler($this->events))(new CloseEvent($event->id()->value));

        $this->deleteEvent($event->id()->value);

        self::assertNull($this->events->ofId($event->id()));
        self::assertSame([], $this->sessions->ofEvent($event->id()));
        self::assertSame(0, $this->thumbnails->count());
    }

    public function testAnExpiredEventCanBeDeletedToo(): void
    {
        $event = $this->createEvent(validUntil: '2026-12-07 12:00');
        $this->clock->set('2026-12-08 09:00:00');

        $this->deleteEvent($event->id()->value);

        self::assertSame([], $this->events->all());
    }

    public function testAnEventThatStillTakesUploadsCannotBeDeleted(): void
    {
        $event = $this->createEvent();

        $this->expectExceptionObject(Conflict::eventStillOpen());

        $this->deleteEvent($event->id()->value);
    }

    public function testAnEventWithFilesWaitingKeepsAllItsRecords(): void
    {
        $event = $this->createEvent();
        $anna = $this->startSession($event);
        $ben = $this->startSession($event, 'Ben');
        $this->upload($ben, 'c.jpg');
        (new CloseEventHandler($this->events))(new CloseEvent($event->id()->value));

        try {
            $this->deleteEvent($event->id()->value);
            self::fail('The event was deleted although a file is waiting.');
        } catch (Conflict $error) {
            self::assertEquals(Conflict::filesWaiting(), $error);
        }

        self::assertNotNull($this->sessions->ofId($anna->session->id()), 'Nobody is forgotten when the event stays.');
        self::assertNotNull($this->events->ofId($event->id()));
    }

    public function testDeletingAnUnknownEventFails(): void
    {
        $this->expectExceptionObject(NotFound::event());

        $this->deleteEvent(self::UNKNOWN_ID);
    }

    /**
     * @return list<\Fotokoha\Application\UseCase\Event\UploaderOverview>
     */
    private function listUploaders(Event $event): array
    {
        return (new ListUploadersHandler($this->events, $this->sessions, $this->files, $this->collectionDetector))($event->id()->value);
    }

    private function removeUploader(Event $event, StartedSession $started): void
    {
        (new RemoveUploaderHandler($this->events, $this->sessions, $this->eraser(), $this->mutex))(
            new RemoveUploader($event->id()->value, $started->session->id()->value),
        );
    }

    private function deleteEvent(string $eventId): void
    {
        (new DeleteEventHandler(
            $this->events,
            $this->sessions,
            $this->files,
            $this->collectionDetector,
            $this->eraser(),
            $this->clock,
            $this->mutex,
        ))(new DeleteEvent($eventId));
    }

    private function eraser(): UploaderRecordEraser
    {
        return new UploaderRecordEraser(
            $this->sessions,
            $this->files,
            $this->pendingUploads,
            $this->chunks,
            $this->thumbnails,
            $this->collectionDetector,
        );
    }
}
