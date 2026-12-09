<?php

declare(strict_types=1);

namespace Fotokoha\Application\UseCase\Event;

use Fotokoha\Application\Exception\NotFound;
use Fotokoha\Application\Port\EventRepository;
use Fotokoha\Domain\Event\EventId;
use Fotokoha\Domain\Shared\ByteSize;
use Fotokoha\Domain\Shared\StorageLimit;

final readonly class ReviseEventHandler
{
    public function __construct(private EventRepository $events)
    {
    }

    public function __invoke(ReviseEvent $command): void
    {
        $event = $this->events->ofId(EventId::fromString($command->eventId)) ?? throw NotFound::event();

        if (null !== $command->title) {
            $event->rename($command->title);
        }

        if (null !== $command->totalLimitBytes) {
            $event->changeTotalLimit(StorageLimit::of(ByteSize::fromBytes($command->totalLimitBytes)));
        }

        if (null !== $command->rightsDeclarationText) {
            $event->reviseRightsDeclaration($command->rightsDeclarationText);
        }

        if (null !== $command->validUntil) {
            $event->extendValidityUntil($command->validUntil);
        }

        $this->events->save($event);
    }
}
