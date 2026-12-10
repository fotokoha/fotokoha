<?php

declare(strict_types=1);

namespace Fotokoha\Application\UseCase\Upload;

use Fotokoha\Application\Exception\StorageFull;
use Fotokoha\Application\Port\ChunkStore;
use Fotokoha\Application\Port\Clock;
use Fotokoha\Application\Port\FileStorage;
use Fotokoha\Application\Port\IdGenerator;
use Fotokoha\Application\Port\Mutex;
use Fotokoha\Application\Port\PendingUploadRepository;
use Fotokoha\Application\Port\UploadedFileRepository;
use Fotokoha\Application\Service\UploaderAccess;
use Fotokoha\Application\Upload\PendingUpload;
use Fotokoha\Application\Upload\PendingUploadId;
use Fotokoha\Domain\Shared\ByteSize;
use Fotokoha\Domain\Upload\OriginalFileName;
use Fotokoha\Domain\Upload\UploadedFile;

/**
 * Checks every limit against the announced size before the first byte is
 * accepted. Unfinished uploads count with their announced size, so several
 * parallel uploads cannot overshoot a limit together.
 */
final readonly class BeginUploadHandler
{
    public function __construct(
        private UploaderAccess $access,
        private UploadedFileRepository $files,
        private PendingUploadRepository $pendingUploads,
        private ChunkStore $chunks,
        private FileStorage $storage,
        private IdGenerator $ids,
        private Clock $clock,
        private Mutex $mutex,
    ) {
    }

    public function __invoke(BeginUpload $command): PendingUploadId
    {
        $context = $this->access->authenticateWhileOpen($command->sessionToken);
        $session = $context->session;
        $event = $context->event;

        $originalName = OriginalFileName::fromString($command->originalName);
        $size = ByteSize::fromBytes($command->announcedBytes);

        UploadedFile::assertAcceptableSize($size);

        // One at a time per event: otherwise parallel uploads would each
        // see room that the others are about to take.
        return $this->mutex->synchronized('event-'.$event->id()->value, function () use ($session, $event, $originalName, $size): PendingUploadId {
            $session->assertHasRoomFor(
                $this->files->storedBytesOfSession($session->id())
                    ->plus($this->pendingUploads->announcedBytesOfSession($session->id())),
                $size,
            );
            $event->assertHasRoomFor(
                $this->files->storedBytesOfEvent($event->id())
                    ->plus($this->pendingUploads->announcedBytesOfEvent($event->id())),
                $size,
            );

            $freeSpace = $this->storage->freeSpace();

            if (null !== $freeSpace && $size->isGreaterThan($freeSpace)) {
                throw new StorageFull();
            }

            $upload = PendingUpload::announce(
                PendingUploadId::fromString($this->ids->next()),
                $session->id(),
                $event->id(),
                $originalName,
                $size,
                $this->clock->now(),
            );
            $this->chunks->create($upload->id());
            $this->pendingUploads->save($upload);

            return $upload->id();
        });
    }
}
