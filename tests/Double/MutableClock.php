<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Double;

use Fotokoha\Application\Port\Clock;

final class MutableClock implements Clock
{
    private \DateTimeImmutable $now;

    public function __construct(string $now = '2026-12-06 09:00:00', private readonly string $timezone = 'Europe/Berlin')
    {
        $this->now = new \DateTimeImmutable($now, new \DateTimeZone($timezone));
    }

    public function now(): \DateTimeImmutable
    {
        return $this->now;
    }

    public function set(string $now): void
    {
        $this->now = new \DateTimeImmutable($now, new \DateTimeZone($this->timezone));
    }

    public function advance(string $interval): void
    {
        $this->now = $this->now->add(new \DateInterval($interval));
    }
}
