<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Double;

use Fotokoha\Application\Port\AppStateStore;

final class InMemoryAppStateStore implements AppStateStore
{
    /**
     * @var array<string, string>
     */
    private array $values = [];

    public function get(string $key): ?string
    {
        return $this->values[$key] ?? null;
    }

    public function set(string $key, string $value): void
    {
        $this->values[$key] = $value;
    }
}
