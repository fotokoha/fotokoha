<?php

declare(strict_types=1);

namespace Fotokoha\Application\UseCase\Event;

/**
 * Null leaves a setting as it is.
 */
final readonly class ReviseEvent
{
    public function __construct(
        public string $eventId,
        public ?string $title = null,
        public ?int $totalLimitBytes = null,
        public ?string $rightsDeclarationText = null,
        public ?\DateTimeImmutable $validUntil = null,
    ) {
    }
}
