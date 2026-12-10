<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\System;

use Fotokoha\Application\Port\Mutex;

/**
 * A lock file per key. flock() needs no daemon and no extension, and the
 * operating system releases the lock when a request dies.
 */
final readonly class FlockMutex implements Mutex
{
    public function __construct(private string $lockDir)
    {
    }

    public function synchronized(string $key, \Closure $work): mixed
    {
        if (!is_dir($this->lockDir) && !@mkdir($this->lockDir, 0755, true) && !is_dir($this->lockDir)) {
            throw new \RuntimeException('Could not create the folder for lock files.');
        }

        // The key is hashed: no key can name a path.
        $file = @fopen($this->lockDir.'/'.hash('sha256', $key).'.lock', 'c');

        if (false === $file || !flock($file, \LOCK_EX)) {
            throw new \RuntimeException('Could not take a lock.');
        }

        try {
            return $work();
        } finally {
            flock($file, \LOCK_UN);
            fclose($file);
        }
    }
}
