<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Install;

/**
 * One thing the server offers or lacks. The name is the last part of a
 * translation key; the detail is a version or path to show beside it.
 */
final readonly class Requirement
{
    public function __construct(
        public string $name,
        public bool $met,
        public bool $required,
        public string $detail = '',
    ) {
    }

    public function blocksInstallation(): bool
    {
        return $this->required && !$this->met;
    }
}
