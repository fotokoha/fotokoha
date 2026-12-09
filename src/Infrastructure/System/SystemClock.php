<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\System;

use Fotokoha\Application\Port\Clock;
use Symfony\Component\Clock\ClockInterface;

final readonly class SystemClock implements Clock
{
    public function __construct(private ClockInterface $clock)
    {
    }

    /**
     * Whole seconds: the database stores no fractions, and a moment must
     * be the same before and after it was saved.
     */
    public function now(): \DateTimeImmutable
    {
        $now = $this->clock->now();

        return $now->setTime((int) $now->format('G'), (int) $now->format('i'), (int) $now->format('s'));
    }
}
