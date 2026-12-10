<?php

declare(strict_types=1);

namespace Fotokoha\Application\UseCase\Event;

use Fotokoha\Application\Exception\Conflict;
use Fotokoha\Application\Exception\NotFound;
use Fotokoha\Application\Port\Clock;
use Fotokoha\Application\Port\EventRepository;
use Fotokoha\Application\Port\Mutex;
use Fotokoha\Application\Port\UploadedFileRepository;
use Fotokoha\Application\Port\UploaderSessionRepository;
use Fotokoha\Application\Service\CollectionDetector;
use Fotokoha\Application\Service\UploaderContext;
use Fotokoha\Application\Service\UploaderRecordEraser;
use Fotokoha\Domain\Event\EventId;
use Fotokoha\Domain\Shared\InvalidValue;

/**
 * Removes an event and everything recorded about its uploaders. Possible
 * once the link no longer takes uploads and nothing is left to collect.
 */
final readonly class DeleteEventHandler
{
    public function __construct(
        private EventRepository $events,
        private UploaderSessionRepository $sessions,
        private UploadedFileRepository $files,
        private CollectionDetector $collectionDetector,
        private UploaderRecordEraser $eraser,
        private Clock $clock,
        private Mutex $mutex,
    ) {
    }

    public function __invoke(DeleteEvent $command): void
    {
        try {
            $eventId = EventId::fromString($command->eventId);
        } catch (InvalidValue) {
            throw NotFound::event();
        }

        $this->mutex->synchronized('event-'.$eventId->value, function () use ($eventId): void {
            $event = $this->events->ofId($eventId) ?? throw NotFound::event();

            if ($event->acceptsUploadsAt($this->clock->now())) {
                throw Conflict::eventStillOpen();
            }

            $contexts = array_map(
                static fn ($session): UploaderContext => new UploaderContext($event, $session),
                $this->sessions->ofEvent($eventId),
            );

            // All or nothing: look at every folder before forgetting anyone.
            foreach ($contexts as $context) {
                if ([] !== $this->collectionDetector->stillStored($context, $this->files->ofSession($context->session->id()))) {
                    throw Conflict::filesWaiting();
                }
            }

            foreach ($contexts as $context) {
                $this->eraser->erase($context);
            }

            $this->events->remove($event);
        });
    }
}
