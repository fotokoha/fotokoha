<?php

declare(strict_types=1);

namespace Fotokoha\Application\UseCase\Event;

use Fotokoha\Domain\Event\Event;
use Fotokoha\Domain\Shared\ByteSize;

final readonly class EventOverview
{
    public function __construct(
        public Event $event,
        public bool $acceptingUploads,
        public int $uploaders,
        public int $storedFiles,
        public int $collectedFiles,
        public ByteSize $storedBytes,
    ) {
    }
}
