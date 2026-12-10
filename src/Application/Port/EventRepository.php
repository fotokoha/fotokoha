<?php

declare(strict_types=1);

namespace Fotokoha\Application\Port;

use Fotokoha\Domain\Event\Event;
use Fotokoha\Domain\Event\EventId;
use Fotokoha\Domain\Event\LinkToken;
use Fotokoha\Domain\Shared\FolderName;

interface EventRepository
{
    public function save(Event $event): void;

    public function ofId(EventId $id): ?Event;

    public function ofLinkToken(LinkToken $token): ?Event;

    public function ofFolder(FolderName $folder): ?Event;

    public function remove(Event $event): void;

    /**
     * @return list<Event>
     */
    public function all(): array;
}
