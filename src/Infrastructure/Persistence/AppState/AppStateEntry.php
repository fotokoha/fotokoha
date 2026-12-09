<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Persistence\AppState;

class AppStateEntry
{
    public function __construct(
        private readonly string $key,
        private string $value,
    ) {
    }

    public function key(): string
    {
        return $this->key;
    }

    public function value(): string
    {
        return $this->value;
    }

    public function change(string $value): void
    {
        $this->value = $value;
    }
}
