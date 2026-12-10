<?php

declare(strict_types=1);

namespace Fotokoha\Application\Port;

use Fotokoha\Domain\Event\EventId;
use Fotokoha\Domain\Shared\FolderName;
use Fotokoha\Domain\Uploader\SessionTokenHash;
use Fotokoha\Domain\Uploader\UploaderSession;
use Fotokoha\Domain\Uploader\UploaderSessionId;

interface UploaderSessionRepository
{
    public function save(UploaderSession $session): void;

    public function ofId(UploaderSessionId $id): ?UploaderSession;

    public function ofTokenHash(SessionTokenHash $hash): ?UploaderSession;

    public function ofEventAndFolder(EventId $eventId, FolderName $folder): ?UploaderSession;

    public function remove(UploaderSession $session): void;

    /**
     * @return list<UploaderSession>
     */
    public function ofEvent(EventId $eventId): array;
}
