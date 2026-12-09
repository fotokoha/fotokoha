<?php

declare(strict_types=1);

namespace Fotokoha\Application\Upload;

use Fotokoha\Domain\Event\EventId;
use Fotokoha\Domain\Shared\ByteSize;
use Fotokoha\Domain\Upload\OriginalFileName;
use Fotokoha\Domain\Uploader\UploaderSessionId;

/**
 * Progress of a chunked upload that has not been completed yet. Technical
 * state, not part of the domain: it disappears once the file is stored.
 */
final class PendingUpload
{
    private const STALE_AFTER = 'PT24H';

    private ByteSize $offset;

    private function __construct(
        private readonly PendingUploadId $id,
        private readonly UploaderSessionId $sessionId,
        private readonly EventId $eventId,
        private readonly OriginalFileName $originalName,
        private readonly ByteSize $announcedSize,
        private readonly \DateTimeImmutable $createdAt,
    ) {
        $this->offset = ByteSize::zero();
    }

    public static function announce(
        PendingUploadId $id,
        UploaderSessionId $sessionId,
        EventId $eventId,
        OriginalFileName $originalName,
        ByteSize $announcedSize,
        \DateTimeImmutable $now,
    ): self {
        return new self($id, $sessionId, $eventId, $originalName, $announcedSize, $now);
    }

    public function advanceBy(ByteSize $received): void
    {
        $this->offset = $this->offset->plus($received);
    }

    public function remaining(): ByteSize
    {
        return ByteSize::fromBytes(max(0, $this->announcedSize->bytes - $this->offset->bytes));
    }

    public function isComplete(): bool
    {
        return $this->offset->equals($this->announcedSize);
    }

    public function belongsTo(UploaderSessionId $sessionId): bool
    {
        return $this->sessionId->equals($sessionId);
    }

    public function isStaleAt(\DateTimeImmutable $moment): bool
    {
        return $this->createdAt->add(new \DateInterval(self::STALE_AFTER)) < $moment;
    }

    public function id(): PendingUploadId
    {
        return $this->id;
    }

    public function sessionId(): UploaderSessionId
    {
        return $this->sessionId;
    }

    public function eventId(): EventId
    {
        return $this->eventId;
    }

    public function originalName(): OriginalFileName
    {
        return $this->originalName;
    }

    public function announcedSize(): ByteSize
    {
        return $this->announcedSize;
    }

    public function offset(): ByteSize
    {
        return $this->offset;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
