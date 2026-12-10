<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Double;

use Fotokoha\Application\Port\Mutex;

/**
 * Runs the work at once and remembers which keys were locked.
 */
final class RecordingMutex implements Mutex
{
    /** @var list<string> */
    public array $keys = [];

    public function synchronized(string $key, \Closure $work): mixed
    {
        $this->keys[] = $key;

        return $work();
    }
}
