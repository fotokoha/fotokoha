<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Unit\Application;

use Fotokoha\Application\Service\CollectionDetector;
use Fotokoha\Application\Service\UploadCompleter;
use Fotokoha\Application\Service\UploaderAccess;
use Fotokoha\Application\UseCase\Event\CreateEvent;
use Fotokoha\Application\UseCase\Event\CreateEventHandler;
use Fotokoha\Application\UseCase\Upload\AppendChunk;
use Fotokoha\Application\UseCase\Upload\AppendChunkHandler;
use Fotokoha\Application\UseCase\Upload\BeginUpload;
use Fotokoha\Application\UseCase\Upload\BeginUploadHandler;
use Fotokoha\Application\UseCase\Upload\PendingUploadFinder;
use Fotokoha\Application\UseCase\Upload\UploadProgress;
use Fotokoha\Application\UseCase\Uploader\StartedSession;
use Fotokoha\Application\UseCase\Uploader\StartSession;
use Fotokoha\Application\UseCase\Uploader\StartSessionHandler;
use Fotokoha\Domain\Event\Event;
use Fotokoha\Domain\Upload\UploadedFile;
use Fotokoha\Tests\Double\ConfigurableFileInspector;
use Fotokoha\Tests\Double\FixedNameGenerator;
use Fotokoha\Tests\Double\InMemoryAdminRepository;
use Fotokoha\Tests\Double\InMemoryAppStateStore;
use Fotokoha\Tests\Double\InMemoryChunkStore;
use Fotokoha\Tests\Double\InMemoryEventRepository;
use Fotokoha\Tests\Double\InMemoryFileStorage;
use Fotokoha\Tests\Double\InMemoryPendingUploadRepository;
use Fotokoha\Tests\Double\InMemoryThumbnailGenerator;
use Fotokoha\Tests\Double\InMemoryUploadedFileRepository;
use Fotokoha\Tests\Double\InMemoryUploaderSessionRepository;
use Fotokoha\Tests\Double\MutableClock;
use Fotokoha\Tests\Double\PredictableTokenGenerator;
use Fotokoha\Tests\Double\PrefixPasswordHasher;
use Fotokoha\Tests\Double\RecordingDigestMailer;
use Fotokoha\Tests\Double\RecordingManifestWriter;
use Fotokoha\Tests\Double\RecordingMutex;
use Fotokoha\Tests\Double\RecordingPasswordResetMailer;
use Fotokoha\Tests\Double\SequentialIdGenerator;
use PHPUnit\Framework\TestCase;

/**
 * Wires the application layer with in-memory adapters. No database, no
 * filesystem, no framework.
 */
abstract class ApplicationTestCase extends TestCase
{
    protected const GIBIBYTE = 1024 ** 3;
    protected const EVENT_FOLDER = '2026-12-05_sommerfest';

    protected MutableClock $clock;
    protected RecordingMutex $mutex;
    protected SequentialIdGenerator $ids;
    protected PredictableTokenGenerator $tokens;
    protected FixedNameGenerator $names;
    protected PrefixPasswordHasher $hasher;
    protected InMemoryAppStateStore $state;
    protected InMemoryEventRepository $events;
    protected InMemoryUploaderSessionRepository $sessions;
    protected InMemoryUploadedFileRepository $files;
    protected InMemoryPendingUploadRepository $pendingUploads;
    protected InMemoryAdminRepository $admins;
    protected InMemoryFileStorage $storage;
    protected InMemoryChunkStore $chunks;
    protected ConfigurableFileInspector $inspector;
    protected InMemoryThumbnailGenerator $thumbnails;
    protected RecordingManifestWriter $manifest;
    protected RecordingDigestMailer $mailer;
    protected RecordingPasswordResetMailer $resetMailer;
    protected UploaderAccess $access;
    protected CollectionDetector $collectionDetector;
    protected PendingUploadFinder $pendingUploadFinder;

    protected function setUp(): void
    {
        $this->clock = new MutableClock();
        $this->mutex = new RecordingMutex();
        $this->ids = new SequentialIdGenerator();
        $this->tokens = new PredictableTokenGenerator();
        $this->names = new FixedNameGenerator();
        $this->hasher = new PrefixPasswordHasher();
        $this->state = new InMemoryAppStateStore();
        $this->events = new InMemoryEventRepository();
        $this->sessions = new InMemoryUploaderSessionRepository();
        $this->files = new InMemoryUploadedFileRepository($this->sessions);
        $this->pendingUploads = new InMemoryPendingUploadRepository();
        $this->admins = new InMemoryAdminRepository();
        $this->storage = new InMemoryFileStorage();
        $this->chunks = new InMemoryChunkStore();
        $this->inspector = new ConfigurableFileInspector();
        $this->thumbnails = new InMemoryThumbnailGenerator();
        $this->manifest = new RecordingManifestWriter();
        $this->mailer = new RecordingDigestMailer();
        $this->resetMailer = new RecordingPasswordResetMailer();
        $this->access = new UploaderAccess($this->sessions, $this->events, $this->clock);
        $this->collectionDetector = new CollectionDetector($this->storage, $this->files, $this->thumbnails, $this->clock);
        $this->pendingUploadFinder = new PendingUploadFinder($this->pendingUploads);
    }

    protected function at(string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable($time, new \DateTimeZone('Europe/Berlin'));
    }

    protected function createEvent(
        string $folder = self::EVENT_FOLDER,
        string $validUntil = '2026-12-23 23:59',
        int $totalLimitBytes = 50 * self::GIBIBYTE,
        string $title = 'Sommerfest',
    ): Event {
        $handler = new CreateEventHandler($this->events, $this->storage, $this->ids, $this->tokens, $this->clock);
        $id = $handler(new CreateEvent(
            $title,
            $this->at('2026-12-05 00:00'),
            $folder,
            $this->at($validUntil),
            $totalLimitBytes,
            'I grant the club the right to use my pictures.',
        ));

        return $this->events->ofId($id) ?? throw new \LogicException('The event was not saved.');
    }

    protected function startSession(Event $event, ?string $name = 'Anna Müller', bool $attribution = true): StartedSession
    {
        $handler = new StartSessionHandler(
            $this->events,
            $this->sessions,
            $this->ids,
            $this->tokens,
            $this->names,
            $this->clock,
        );

        return $handler(new StartSession($event->linkToken()->value, $name, true, $attribution));
    }

    protected function beginUploadHandler(): BeginUploadHandler
    {
        return new BeginUploadHandler(
            $this->access,
            $this->files,
            $this->pendingUploads,
            $this->chunks,
            $this->storage,
            $this->ids,
            $this->clock,
            $this->mutex,
        );
    }

    protected function appendChunkHandler(): AppendChunkHandler
    {
        return new AppendChunkHandler(
            $this->access,
            $this->pendingUploadFinder,
            $this->pendingUploads,
            $this->chunks,
            new UploadCompleter(
                $this->chunks,
                $this->pendingUploads,
                $this->inspector,
                $this->storage,
                $this->files,
                $this->thumbnails,
                $this->manifest,
                $this->collectionDetector,
                $this->ids,
                $this->clock,
            ),
            $this->mutex,
        );
    }

    protected function beginUpload(StartedSession $started, string $name, int $bytes): string
    {
        return ($this->beginUploadHandler())(new BeginUpload($started->sessionToken, $name, $bytes))->value;
    }

    protected function appendChunk(StartedSession $started, string $uploadId, int $offset, string $data): UploadProgress
    {
        return ($this->appendChunkHandler())(new AppendChunk(
            $started->sessionToken,
            $uploadId,
            $offset,
            self::stream($data),
        ));
    }

    /**
     * Uploads a whole file in one chunk.
     */
    protected function upload(StartedSession $started, string $name, string $content = 'picture bytes'): UploadedFile
    {
        $uploadId = $this->beginUpload($started, $name, \strlen($content));

        return $this->appendChunk($started, $uploadId, 0, $content)->completedFile
            ?? throw new \LogicException('The upload did not complete.');
    }

    protected function folderOf(StartedSession $started): string
    {
        return self::EVENT_FOLDER.'/'.$started->session->folder()->value;
    }

    /**
     * @return resource
     */
    protected static function stream(string $content)
    {
        $stream = fopen('php://memory', 'r+');

        if (false === $stream) {
            throw new \LogicException('Could not open an in-memory stream.');
        }

        fwrite($stream, $content);
        rewind($stream);

        return $stream;
    }
}
