<?php

declare(strict_types=1);

namespace Fotokoha\Application\UseCase\Uploader;

use Fotokoha\Application\Exception\NotFound;
use Fotokoha\Application\Port\Clock;
use Fotokoha\Application\Port\EventRepository;
use Fotokoha\Application\Service\UploaderAccess;
use Fotokoha\Domain\Event\LinkToken;
use Fotokoha\Domain\Shared\InvalidValue;
use Fotokoha\Domain\Uploader\UploaderSession;

final readonly class OpenUploadLinkHandler
{
    public function __construct(
        private EventRepository $events,
        private UploaderAccess $access,
        private Clock $clock,
    ) {
    }

    /**
     * @throws NotFound when the link does not lead to an event
     */
    public function __invoke(OpenUploadLink $query): UploadLinkView
    {
        try {
            $linkToken = LinkToken::fromString($query->linkToken);
        } catch (InvalidValue) {
            throw NotFound::event();
        }

        $event = $this->events->ofLinkToken($linkToken) ?? throw NotFound::event();
        $acceptingUploads = $event->acceptsUploadsAt($this->clock->now());

        return new UploadLinkView(
            $event,
            $acceptingUploads,
            $acceptingUploads ? $this->resumableSession($query->sessionToken, $event->id()->value) : null,
        );
    }

    private function resumableSession(?string $sessionToken, string $eventId): ?UploaderSession
    {
        if (null === $sessionToken) {
            return null;
        }

        try {
            $session = $this->access->authenticate($sessionToken)->session;
        } catch (NotFound) {
            return null;
        }

        return $session->eventId()->value === $eventId ? $session : null;
    }
}
