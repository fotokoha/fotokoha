<?php

declare(strict_types=1);

namespace Fotokoha\Application\UseCase\Event;

use Fotokoha\Application\Port\Clock;
use Fotokoha\Application\Port\EventRepository;
use Fotokoha\Application\Port\UploadedFileRepository;
use Fotokoha\Application\Port\UploaderSessionRepository;
use Fotokoha\Application\Service\CollectionDetector;
use Fotokoha\Application\Service\UploaderContext;
use Fotokoha\Domain\Event\Event;
use Fotokoha\Domain\Shared\ByteSize;
use Fotokoha\Domain\Upload\FileStatus;

/**
 * The admin's overview. Looking at it also notices collected files.
 */
final readonly class ListEventOverviewsHandler
{
    public function __construct(
        private EventRepository $events,
        private UploaderSessionRepository $sessions,
        private UploadedFileRepository $files,
        private CollectionDetector $collectionDetector,
        private Clock $clock,
    ) {
    }

    /**
     * @return list<EventOverview>
     */
    public function __invoke(): array
    {
        return array_map($this->overviewOf(...), $this->events->all());
    }

    private function overviewOf(Event $event): EventOverview
    {
        $sessions = $this->sessions->ofEvent($event->id());
        $storedFiles = 0;
        $collectedFiles = 0;
        $storedBytes = ByteSize::zero();

        foreach ($sessions as $session) {
            $files = $this->files->ofSession($session->id());
            $stillStored = $this->collectionDetector->stillStored(new UploaderContext($event, $session), $files);

            $storedFiles += \count($stillStored);

            foreach ($stillStored as $file) {
                $storedBytes = $storedBytes->plus($file->size());
            }

            foreach ($files as $file) {
                if (FileStatus::Collected === $file->status()) {
                    ++$collectedFiles;
                }
            }
        }

        return new EventOverview(
            $event,
            $event->acceptsUploadsAt($this->clock->now()),
            \count($sessions),
            $storedFiles,
            $collectedFiles,
            $storedBytes,
        );
    }
}
