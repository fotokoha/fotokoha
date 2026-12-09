<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Double;

use Fotokoha\Application\Port\PendingUploadRepository;
use Fotokoha\Application\Upload\PendingUpload;
use Fotokoha\Application\Upload\PendingUploadId;
use Fotokoha\Domain\Event\EventId;
use Fotokoha\Domain\Shared\ByteSize;
use Fotokoha\Domain\Uploader\UploaderSessionId;

final class InMemoryPendingUploadRepository implements PendingUploadRepository
{
    /**
     * @var array<string, PendingUpload>
     */
    private array $uploads = [];

    public function save(PendingUpload $upload): void
    {
        $this->uploads[$upload->id()->value] = $upload;
    }

    public function ofId(PendingUploadId $id): ?PendingUpload
    {
        return $this->uploads[$id->value] ?? null;
    }

    public function remove(PendingUpload $upload): void
    {
        unset($this->uploads[$upload->id()->value]);
    }

    public function all(): array
    {
        return array_values($this->uploads);
    }

    public function announcedBytesOfSession(UploaderSessionId $sessionId): ByteSize
    {
        $total = ByteSize::zero();

        foreach ($this->uploads as $upload) {
            if ($upload->belongsTo($sessionId)) {
                $total = $total->plus($upload->announcedSize());
            }
        }

        return $total;
    }

    public function announcedBytesOfEvent(EventId $eventId): ByteSize
    {
        $total = ByteSize::zero();

        foreach ($this->uploads as $upload) {
            if ($upload->eventId()->equals($eventId)) {
                $total = $total->plus($upload->announcedSize());
            }
        }

        return $total;
    }
}
