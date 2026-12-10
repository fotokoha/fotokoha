<?php

declare(strict_types=1);

namespace Fotokoha\Application\UseCase\Event;

use Fotokoha\Application\Exception\NotFound;
use Fotokoha\Application\Port\EventRepository;
use Fotokoha\Application\Port\Mutex;
use Fotokoha\Application\Port\UploaderSessionRepository;
use Fotokoha\Application\Service\UploaderContext;
use Fotokoha\Application\Service\UploaderRecordEraser;
use Fotokoha\Domain\Event\EventId;
use Fotokoha\Domain\Shared\InvalidValue;
use Fotokoha\Domain\Uploader\UploaderSessionId;

/**
 * Removes what is recorded about one uploader of an event, for example
 * when that person asks for it. Possible once none of their files is
 * left in the storage target.
 */
final readonly class RemoveUploaderHandler
{
    public function __construct(
        private EventRepository $events,
        private UploaderSessionRepository $sessions,
        private UploaderRecordEraser $eraser,
        private Mutex $mutex,
    ) {
    }

    public function __invoke(RemoveUploader $command): void
    {
        try {
            $eventId = EventId::fromString($command->eventId);
            $sessionId = UploaderSessionId::fromString($command->sessionId);
        } catch (InvalidValue) {
            throw NotFound::session();
        }

        $this->mutex->synchronized('event-'.$eventId->value, function () use ($eventId, $sessionId): void {
            $event = $this->events->ofId($eventId) ?? throw NotFound::event();
            $session = $this->sessions->ofId($sessionId);

            if (null === $session || !$session->eventId()->equals($eventId)) {
                throw NotFound::session();
            }

            $this->eraser->erase(new UploaderContext($event, $session));
        });
    }
}
