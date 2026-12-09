<?php

declare(strict_types=1);

namespace Fotokoha\Application\Port;

/**
 * Small persistent key-value memory for operational state.
 */
interface AppStateStore
{
    public function get(string $key): ?string;

    public function set(string $key, string $value): void;
}
