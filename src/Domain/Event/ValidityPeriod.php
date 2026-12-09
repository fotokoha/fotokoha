<?php

declare(strict_types=1);

namespace Fotokoha\Domain\Event;

use Fotokoha\Domain\Shared\InvalidValue;

/**
 * How long an upload link works. It never reaches further than 30 days from
 * the moment the event was created, also after an extension.
 */
final readonly class ValidityPeriod
{
    public const MAX_DAYS = 30;

    private function __construct(
        public \DateTimeImmutable $startsAt,
        public \DateTimeImmutable $endsAt,
    ) {
    }

    public static function between(\DateTimeImmutable $startsAt, \DateTimeImmutable $endsAt): self
    {
        if ($endsAt <= $startsAt) {
            throw new InvalidValue('The validity must end after it starts.');
        }

        if ($endsAt > self::latestEndFor($startsAt)) {
            throw new InvalidValue(\sprintf('The validity may last at most %d days.', self::MAX_DAYS));
        }

        return new self($startsAt, $endsAt);
    }

    public function extendedTo(\DateTimeImmutable $endsAt): self
    {
        if ($endsAt <= $this->endsAt) {
            throw new InvalidValue('An extension must end later than the current validity.');
        }

        return self::between($this->startsAt, $endsAt);
    }

    public function latestPossibleEnd(): \DateTimeImmutable
    {
        return self::latestEndFor($this->startsAt);
    }

    public function hasEndedAt(\DateTimeImmutable $moment): bool
    {
        return $moment > $this->endsAt;
    }

    private static function latestEndFor(\DateTimeImmutable $startsAt): \DateTimeImmutable
    {
        return $startsAt->add(new \DateInterval(\sprintf('P%dD', self::MAX_DAYS)));
    }
}
