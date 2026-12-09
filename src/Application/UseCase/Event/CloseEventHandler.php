<?php

declare(strict_types=1);

namespace Fotokoha\Application\UseCase\Event;

use Fotokoha\Application\Exception\NotFound;
use Fotokoha\Application\Port\EventRepository;
use Fotokoha\Domain\Event\EventId;

final readonly class CloseEventHandler
{
    public function __construct(private EventRepository $events)
    {
    }

    public function __invoke(CloseEvent $command): void
    {
        $event = $this->events->ofId(EventId::fromString($command->eventId)) ?? throw NotFound::event();

        $event->close();
        $this->events->save($event);
    }
}
