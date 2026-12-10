<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Double;

use Fotokoha\Application\Port\EventRepository;
use Fotokoha\Domain\Event\Event;
use Fotokoha\Domain\Event\EventId;
use Fotokoha\Domain\Event\LinkToken;
use Fotokoha\Domain\Shared\FolderName;

final class InMemoryEventRepository implements EventRepository
{
    /**
     * @var array<string, Event>
     */
    private array $events = [];

    public function save(Event $event): void
    {
        $this->events[$event->id()->value] = $event;
    }

    public function ofId(EventId $id): ?Event
    {
        return $this->events[$id->value] ?? null;
    }

    public function ofLinkToken(LinkToken $token): ?Event
    {
        foreach ($this->events as $event) {
            if ($event->linkToken()->equals($token)) {
                return $event;
            }
        }

        return null;
    }

    public function ofFolder(FolderName $folder): ?Event
    {
        foreach ($this->events as $event) {
            if ($event->folder()->equals($folder)) {
                return $event;
            }
        }

        return null;
    }

    public function remove(Event $event): void
    {
        unset($this->events[$event->id()->value]);
    }

    public function all(): array
    {
        return array_values($this->events);
    }
}
