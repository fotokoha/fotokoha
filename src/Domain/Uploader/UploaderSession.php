<?php

declare(strict_types=1);

namespace Fotokoha\Domain\Uploader;

use Fotokoha\Domain\Event\EventId;
use Fotokoha\Domain\Shared\ByteSize;
use Fotokoha\Domain\Shared\FolderName;
use Fotokoha\Domain\Shared\LimitExceeded;
use Fotokoha\Domain\Shared\LimitScope;
use Fotokoha\Domain\Upload\UploadLimits;

/**
 * One uploader in one browser for one event. A session only exists once the
 * rights declaration has been accepted, so there is no upload without consent.
 */
final class UploaderSession
{
    private function __construct(
        private readonly UploaderSessionId $id,
        private readonly EventId $eventId,
        private readonly DisplayName $displayName,
        private readonly FolderName $folder,
        private readonly SessionTokenHash $tokenHash,
        private readonly bool $attributionRequested,
        private readonly ConsentRecord $consent,
        private readonly \DateTimeImmutable $startedAt,
    ) {
    }

    public static function start(
        UploaderSessionId $id,
        EventId $eventId,
        DisplayName $displayName,
        FolderName $folder,
        SessionTokenHash $tokenHash,
        bool $attributionRequested,
        ConsentRecord $consent,
        \DateTimeImmutable $now,
    ): self {
        return new self($id, $eventId, $displayName, $folder, $tokenHash, $attributionRequested, $consent, $now);
    }

    public function isAuthenticatedBy(string $token): bool
    {
        return $this->tokenHash->matches($token);
    }

    /**
     * @param ByteSize $used what this session occupies so far
     */
    public function assertHasRoomFor(ByteSize $used, ByteSize $additional): void
    {
        $limit = UploadLimits::perSession();

        if (!$limit->allows($used, $additional)) {
            throw LimitExceeded::of(LimitScope::Session, $limit);
        }
    }

    public function id(): UploaderSessionId
    {
        return $this->id;
    }

    public function eventId(): EventId
    {
        return $this->eventId;
    }

    public function displayName(): DisplayName
    {
        return $this->displayName;
    }

    public function folder(): FolderName
    {
        return $this->folder;
    }

    public function tokenHash(): SessionTokenHash
    {
        return $this->tokenHash;
    }

    public function attributionRequested(): bool
    {
        return $this->attributionRequested;
    }

    public function consent(): ConsentRecord
    {
        return $this->consent;
    }

    public function startedAt(): \DateTimeImmutable
    {
        return $this->startedAt;
    }
}
