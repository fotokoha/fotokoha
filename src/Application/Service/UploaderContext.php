<?php

declare(strict_types=1);

namespace Fotokoha\Application\Service;

use Fotokoha\Application\Port\StorageLocation;
use Fotokoha\Domain\Event\Event;
use Fotokoha\Domain\Upload\StoredFileName;
use Fotokoha\Domain\Uploader\UploaderSession;

/**
 * An authenticated uploader together with the event the session belongs to.
 */
final readonly class UploaderContext
{
    public function __construct(
        public Event $event,
        public UploaderSession $session,
    ) {
    }

    public function locationOf(StoredFileName $fileName): StorageLocation
    {
        return new StorageLocation($this->event->folder(), $this->session->folder(), $fileName);
    }
}
