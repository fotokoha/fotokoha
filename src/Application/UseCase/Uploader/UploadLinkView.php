<?php

declare(strict_types=1);

namespace Fotokoha\Application\UseCase\Uploader;

use Fotokoha\Domain\Event\Event;
use Fotokoha\Domain\Uploader\UploaderSession;

final readonly class UploadLinkView
{
    /**
     * @param UploaderSession|null $resumableSession an earlier session of this browser for this event
     */
    public function __construct(
        public Event $event,
        public bool $acceptingUploads,
        public ?UploaderSession $resumableSession,
    ) {
    }
}
