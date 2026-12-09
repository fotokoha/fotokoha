<?php

declare(strict_types=1);

namespace Fotokoha\Application\Port;

use Fotokoha\Application\Upload\PendingUpload;
use Fotokoha\Application\Upload\PendingUploadId;
use Fotokoha\Domain\Event\EventId;
use Fotokoha\Domain\Shared\ByteSize;
use Fotokoha\Domain\Uploader\UploaderSessionId;

interface PendingUploadRepository
{
    public function save(PendingUpload $upload): void;

    public function ofId(PendingUploadId $id): ?PendingUpload;

    public function remove(PendingUpload $upload): void;

    /**
     * @return list<PendingUpload>
     */
    public function all(): array;

    /**
     * Sum of the announced sizes of this session's unfinished uploads.
     */
    public function announcedBytesOfSession(UploaderSessionId $sessionId): ByteSize;

    /**
     * Sum of the announced sizes of this event's unfinished uploads.
     */
    public function announcedBytesOfEvent(EventId $eventId): ByteSize;
}
