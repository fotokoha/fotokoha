<?php

declare(strict_types=1);

namespace Fotokoha\Application\Service;

use Fotokoha\Application\Exception\NotFound;
use Fotokoha\Application\Port\Clock;
use Fotokoha\Application\Port\EventRepository;
use Fotokoha\Application\Port\UploaderSessionRepository;
use Fotokoha\Domain\Event\UploadsNotAccepted;
use Fotokoha\Domain\Shared\InvalidValue;
use Fotokoha\Domain\Uploader\SessionTokenHash;

/**
 * Turns the session token from the browser cookie into an uploader.
 */
final readonly class UploaderAccess
{
    public function __construct(
        private UploaderSessionRepository $sessions,
        private EventRepository $events,
        private Clock $clock,
    ) {
    }

    /**
     * @throws NotFound when the token does not identify a session
     */
    public function authenticate(#[\SensitiveParameter] string $sessionToken): UploaderContext
    {
        try {
            $hash = SessionTokenHash::fromToken($sessionToken);
        } catch (InvalidValue) {
            throw NotFound::session();
        }

        $session = $this->sessions->ofTokenHash($hash) ?? throw NotFound::session();
        $event = $this->events->ofId($session->eventId()) ?? throw NotFound::event();

        return new UploaderContext($event, $session);
    }

    /**
     * Uploaders work with their files only while the link is valid.
     *
     * @throws NotFound
     * @throws UploadsNotAccepted when the event is closed or expired
     */
    public function authenticateWhileOpen(#[\SensitiveParameter] string $sessionToken): UploaderContext
    {
        $context = $this->authenticate($sessionToken);
        $context->event->assertAcceptsUploadsAt($this->clock->now());

        return $context;
    }
}
