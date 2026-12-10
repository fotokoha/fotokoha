<?php

declare(strict_types=1);

namespace Fotokoha\Application\UseCase\Event;

use Fotokoha\Application\Exception\NotFound;
use Fotokoha\Application\Port\EventRepository;
use Fotokoha\Application\Port\UploadedFileRepository;
use Fotokoha\Application\Port\UploaderSessionRepository;
use Fotokoha\Application\Service\CollectionDetector;
use Fotokoha\Application\Service\UploaderContext;
use Fotokoha\Domain\Event\EventId;
use Fotokoha\Domain\Shared\InvalidValue;
use Fotokoha\Domain\Upload\FileStatus;

/**
 * Who uploaded to an event, for the admin. Looking also notices collected files.
 */
final readonly class ListUploadersHandler
{
    public function __construct(
        private EventRepository $events,
        private UploaderSessionRepository $sessions,
        private UploadedFileRepository $files,
        private CollectionDetector $collectionDetector,
    ) {
    }

    /**
     * @return list<UploaderOverview> in the order the sessions began
     */
    public function __invoke(string $eventId): array
    {
        try {
            $event = $this->events->ofId(EventId::fromString($eventId)) ?? throw NotFound::event();
        } catch (InvalidValue) {
            throw NotFound::event();
        }

        $overviews = [];

        foreach ($this->sessions->ofEvent($event->id()) as $session) {
            $files = $this->files->ofSession($session->id());
            $stillStored = $this->collectionDetector->stillStored(new UploaderContext($event, $session), $files);
            $collected = array_filter($files, static fn ($file): bool => FileStatus::Collected === $file->status());

            $overviews[] = new UploaderOverview($session, \count($stillStored), \count($collected));
        }

        return $overviews;
    }
}
