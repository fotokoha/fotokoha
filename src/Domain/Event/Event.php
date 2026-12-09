<?php

declare(strict_types=1);

namespace Fotokoha\Domain\Event;

use Fotokoha\Domain\Shared\ByteSize;
use Fotokoha\Domain\Shared\FolderName;
use Fotokoha\Domain\Shared\InvalidValue;
use Fotokoha\Domain\Shared\LimitExceeded;
use Fotokoha\Domain\Shared\LimitScope;
use Fotokoha\Domain\Shared\StorageLimit;

final class Event
{
    private const MAX_TITLE_LENGTH = 150;

    private EventStatus $status = EventStatus::Open;

    private function __construct(
        private readonly EventId $id,
        private string $title,
        private readonly \DateTimeImmutable $date,
        private readonly FolderName $folder,
        private readonly LinkToken $linkToken,
        private ValidityPeriod $validity,
        private StorageLimit $totalLimit,
        private RightsDeclaration $rightsDeclaration,
    ) {
    }

    public static function schedule(
        EventId $id,
        string $title,
        \DateTimeImmutable $date,
        FolderName $folder,
        LinkToken $linkToken,
        \DateTimeImmutable $validUntil,
        StorageLimit $totalLimit,
        RightsDeclaration $rightsDeclaration,
        \DateTimeImmutable $now,
    ): self {
        return new self(
            $id,
            self::validTitle($title),
            $date,
            $folder,
            $linkToken,
            ValidityPeriod::between($now, $validUntil),
            $totalLimit,
            $rightsDeclaration,
        );
    }

    public function rename(string $title): void
    {
        $this->title = self::validTitle($title);
    }

    public function close(): void
    {
        $this->status = EventStatus::Closed;
    }

    public function extendValidityUntil(\DateTimeImmutable $validUntil): void
    {
        $this->assertOpen();
        $this->validity = $this->validity->extendedTo($validUntil);
    }

    public function reviseRightsDeclaration(string $text): void
    {
        $this->assertOpen();
        $this->rightsDeclaration = $this->rightsDeclaration->revised($text);
    }

    public function changeTotalLimit(StorageLimit $totalLimit): void
    {
        $this->assertOpen();
        $this->totalLimit = $totalLimit;
    }

    public function acceptsUploadsAt(\DateTimeImmutable $moment): bool
    {
        return EventStatus::Open === $this->status && !$this->validity->hasEndedAt($moment);
    }

    public function assertAcceptsUploadsAt(\DateTimeImmutable $moment): void
    {
        if (EventStatus::Closed === $this->status) {
            throw UploadsNotAccepted::becauseClosed();
        }

        if ($this->validity->hasEndedAt($moment)) {
            throw UploadsNotAccepted::becauseExpired();
        }
    }

    /**
     * @param ByteSize $used what all uploaders of this event occupy so far
     */
    public function assertHasRoomFor(ByteSize $used, ByteSize $additional): void
    {
        if (!$this->totalLimit->allows($used, $additional)) {
            throw LimitExceeded::of(LimitScope::Event, $this->totalLimit);
        }
    }

    public function id(): EventId
    {
        return $this->id;
    }

    public function title(): string
    {
        return $this->title;
    }

    public function date(): \DateTimeImmutable
    {
        return $this->date;
    }

    public function folder(): FolderName
    {
        return $this->folder;
    }

    public function linkToken(): LinkToken
    {
        return $this->linkToken;
    }

    public function validity(): ValidityPeriod
    {
        return $this->validity;
    }

    public function totalLimit(): StorageLimit
    {
        return $this->totalLimit;
    }

    public function rightsDeclaration(): RightsDeclaration
    {
        return $this->rightsDeclaration;
    }

    public function status(): EventStatus
    {
        return $this->status;
    }

    private function assertOpen(): void
    {
        if (EventStatus::Closed === $this->status) {
            throw EventIsClosed::cannotBeChanged();
        }
    }

    private static function validTitle(string $title): string
    {
        $trimmed = trim($title);

        if ('' === $trimmed || mb_strlen($trimmed) > self::MAX_TITLE_LENGTH) {
            throw new InvalidValue(\sprintf('An event title needs 1 to %d characters.', self::MAX_TITLE_LENGTH));
        }

        return $trimmed;
    }
}
