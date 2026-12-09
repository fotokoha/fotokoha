<?php

declare(strict_types=1);

namespace Fotokoha\Application\UseCase\Uploader;

final readonly class StartSession
{
    /**
     * @param string|null $name null or blank lets Fotokoha invent a one-off name
     */
    public function __construct(
        public string $linkToken,
        public ?string $name,
        public bool $consentGiven,
        public bool $attributionRequested,
    ) {
    }
}
