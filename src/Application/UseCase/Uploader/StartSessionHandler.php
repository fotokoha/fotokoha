<?php

declare(strict_types=1);

namespace Fotokoha\Application\UseCase\Uploader;

use Fotokoha\Application\Exception\Conflict;
use Fotokoha\Application\Exception\ConsentRequired;
use Fotokoha\Application\Exception\NotFound;
use Fotokoha\Application\Port\Clock;
use Fotokoha\Application\Port\EventRepository;
use Fotokoha\Application\Port\IdGenerator;
use Fotokoha\Application\Port\NameGenerator;
use Fotokoha\Application\Port\TokenGenerator;
use Fotokoha\Application\Port\UploaderSessionRepository;
use Fotokoha\Domain\Event\Event;
use Fotokoha\Domain\Event\LinkToken;
use Fotokoha\Domain\Shared\FolderName;
use Fotokoha\Domain\Shared\InvalidValue;
use Fotokoha\Domain\Uploader\ConsentRecord;
use Fotokoha\Domain\Uploader\DisplayName;
use Fotokoha\Domain\Uploader\SessionTokenHash;
use Fotokoha\Domain\Uploader\UploaderSession;
use Fotokoha\Domain\Uploader\UploaderSessionId;

final readonly class StartSessionHandler
{
    private const FOLDER_ATTEMPTS = 10;

    public function __construct(
        private EventRepository $events,
        private UploaderSessionRepository $sessions,
        private IdGenerator $ids,
        private TokenGenerator $tokens,
        private NameGenerator $names,
        private Clock $clock,
    ) {
    }

    public function __invoke(StartSession $command): StartedSession
    {
        try {
            $linkToken = LinkToken::fromString($command->linkToken);
        } catch (InvalidValue) {
            throw NotFound::event();
        }

        $event = $this->events->ofLinkToken($linkToken) ?? throw NotFound::event();
        $now = $this->clock->now();
        $event->assertAcceptsUploadsAt($now);

        if (!$command->consentGiven) {
            throw new ConsentRequired();
        }

        $name = null === $command->name || '' === trim($command->name)
            ? $this->names->oneOffName()
            : DisplayName::fromString($command->name);
        $sessionToken = $this->tokens->sessionToken();

        $session = UploaderSession::start(
            UploaderSessionId::fromString($this->ids->next()),
            $event->id(),
            $name,
            $this->freeFolderFor($event, $name),
            SessionTokenHash::fromToken($sessionToken),
            $command->attributionRequested,
            ConsentRecord::to($event->rightsDeclaration(), $now),
            $now,
        );
        $this->sessions->save($session);

        return new StartedSession($session, $sessionToken);
    }

    private function freeFolderFor(Event $event, DisplayName $name): FolderName
    {
        for ($attempt = 0; $attempt < self::FOLDER_ATTEMPTS; ++$attempt) {
            $folder = FolderName::forUploader($name->value, $this->tokens->shortId());

            if (null === $this->sessions->ofEventAndFolder($event->id(), $folder)) {
                return $folder;
            }
        }

        throw Conflict::noFreeFolderName();
    }
}
