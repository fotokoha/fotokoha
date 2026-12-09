<?php

declare(strict_types=1);

namespace Fotokoha\Application\Port;

final readonly class DailyDigest
{
    /**
     * @param non-empty-list<EventDigest> $events only events with new uploads in the period
     */
    public function __construct(
        public \DateTimeImmutable $from,
        public \DateTimeImmutable $until,
        public array $events,
    ) {
    }
}
