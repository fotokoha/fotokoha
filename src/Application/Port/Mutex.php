<?php

declare(strict_types=1);

namespace Fotokoha\Application\Port;

/**
 * Lets only one request at a time do a piece of work. Uploads arrive in
 * parallel; checking limits, choosing a free file name and rewriting the
 * manifest must each see what the previous request left behind.
 */
interface Mutex
{
    /**
     * Runs the work while holding the lock for this key and returns its
     * result. Other requests with the same key wait.
     *
     * @template T
     *
     * @param \Closure(): T $work
     *
     * @return T
     */
    public function synchronized(string $key, \Closure $work): mixed;
}
