<?php

declare(strict_types=1);

namespace Fotokoha\Application\UseCase\Event;

use Fotokoha\Application\Exception\Conflict;
use Fotokoha\Application\Port\Clock;
use Fotokoha\Application\Port\EventRepository;
use Fotokoha\Application\Port\FileStorage;
use Fotokoha\Application\Port\IdGenerator;
use Fotokoha\Application\Port\TokenGenerator;
use Fotokoha\Domain\Event\Event;
use Fotokoha\Domain\Event\EventId;
use Fotokoha\Domain\Event\RightsDeclaration;
use Fotokoha\Domain\Shared\ByteSize;
use Fotokoha\Domain\Shared\FolderName;
use Fotokoha\Domain\Shared\StorageLimit;

final readonly class CreateEventHandler
{
    public function __construct(
        private EventRepository $events,
        private FileStorage $storage,
        private IdGenerator $ids,
        private TokenGenerator $tokens,
        private Clock $clock,
    ) {
    }

    public function __invoke(CreateEvent $command): EventId
    {
        $folder = FolderName::fromString($command->folder);

        if (null !== $this->events->ofFolder($folder)) {
            throw Conflict::folderInUse();
        }

        // Before the event exists: a link nobody can upload to helps no one.
        if (!$this->storage->prepareEventFolder($folder)) {
            throw Conflict::storageNotWritable();
        }

        $event = Event::schedule(
            EventId::fromString($this->ids->next()),
            $command->title,
            $command->date,
            $folder,
            $this->tokens->linkToken(),
            $command->validUntil,
            StorageLimit::of(ByteSize::fromBytes($command->totalLimitBytes)),
            RightsDeclaration::initial($command->rightsDeclarationText),
            $this->clock->now(),
        );
        $this->events->save($event);

        return $event->id();
    }
}
