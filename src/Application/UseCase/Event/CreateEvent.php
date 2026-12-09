<?php

declare(strict_types=1);

namespace Fotokoha\Application\UseCase\Event;

final readonly class CreateEvent
{
    public function __construct(
        public string $title,
        public \DateTimeImmutable $date,
        public string $folder,
        public \DateTimeImmutable $validUntil,
        public int $totalLimitBytes,
        public string $rightsDeclarationText,
    ) {
    }
}
