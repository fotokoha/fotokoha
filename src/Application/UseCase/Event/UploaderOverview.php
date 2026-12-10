<?php

declare(strict_types=1);

namespace Fotokoha\Application\UseCase\Event;

use Fotokoha\Domain\Uploader\UploaderSession;

final readonly class UploaderOverview
{
    public function __construct(
        public UploaderSession $session,
        public int $storedFiles,
        public int $collectedFiles,
    ) {
    }
}
