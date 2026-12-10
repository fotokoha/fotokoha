<?php

declare(strict_types=1);

namespace Fotokoha\Application\Port;

use Fotokoha\Domain\Event\EventId;
use Fotokoha\Domain\Shared\ByteSize;
use Fotokoha\Domain\Upload\UploadedFile;
use Fotokoha\Domain\Upload\UploadedFileId;
use Fotokoha\Domain\Uploader\UploaderSessionId;

interface UploadedFileRepository
{
    public function save(UploadedFile $file): void;

    public function ofId(UploadedFileId $id): ?UploadedFile;

    /**
     * Forgets every file of this session, in whatever status.
     */
    public function removeOfSession(UploaderSessionId $sessionId): void;

    /**
     * @return list<UploadedFile> in every status, oldest first
     */
    public function ofSession(UploaderSessionId $sessionId): array;

    /**
     * @return list<UploadedFile> in every status, oldest first
     */
    public function ofEvent(EventId $eventId): array;

    /**
     * Total size of the files of this session that still lie in the storage target.
     */
    public function storedBytesOfSession(UploaderSessionId $sessionId): ByteSize;

    /**
     * Total size of the files of this event that still lie in the storage target.
     */
    public function storedBytesOfEvent(EventId $eventId): ByteSize;
}
