<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Double;

use Fotokoha\Application\Port\UploaderSessionRepository;
use Fotokoha\Domain\Event\EventId;
use Fotokoha\Domain\Shared\FolderName;
use Fotokoha\Domain\Uploader\SessionTokenHash;
use Fotokoha\Domain\Uploader\UploaderSession;
use Fotokoha\Domain\Uploader\UploaderSessionId;

final class InMemoryUploaderSessionRepository implements UploaderSessionRepository
{
    /**
     * @var array<string, UploaderSession>
     */
    private array $sessions = [];

    public function save(UploaderSession $session): void
    {
        $this->sessions[$session->id()->value] = $session;
    }

    public function ofId(UploaderSessionId $id): ?UploaderSession
    {
        return $this->sessions[$id->value] ?? null;
    }

    public function ofTokenHash(SessionTokenHash $hash): ?UploaderSession
    {
        foreach ($this->sessions as $session) {
            if ($session->tokenHash()->value === $hash->value) {
                return $session;
            }
        }

        return null;
    }

    public function ofEventAndFolder(EventId $eventId, FolderName $folder): ?UploaderSession
    {
        foreach ($this->ofEvent($eventId) as $session) {
            if ($session->folder()->equals($folder)) {
                return $session;
            }
        }

        return null;
    }

    public function remove(UploaderSession $session): void
    {
        unset($this->sessions[$session->id()->value]);
    }

    public function ofEvent(EventId $eventId): array
    {
        return array_values(array_filter(
            $this->sessions,
            static fn (UploaderSession $session): bool => $session->eventId()->equals($eventId),
        ));
    }
}
