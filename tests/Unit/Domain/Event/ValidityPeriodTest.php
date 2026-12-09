<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Unit\Domain\Event;

use Fotokoha\Domain\Event\ValidityPeriod;
use Fotokoha\Domain\Shared\InvalidValue;
use PHPUnit\Framework\TestCase;

final class ValidityPeriodTest extends TestCase
{
    public function testAllowsExactlyThirtyDays(): void
    {
        $period = ValidityPeriod::between(self::at('2026-12-01 10:00'), self::at('2026-12-31 10:00'));

        self::assertEquals(self::at('2026-12-31 10:00'), $period->endsAt);
        self::assertEquals(self::at('2026-12-31 10:00'), $period->latestPossibleEnd());
    }

    public function testRejectsMoreThanThirtyDays(): void
    {
        $this->expectException(InvalidValue::class);

        ValidityPeriod::between(self::at('2026-12-01 10:00'), self::at('2026-12-31 10:01'));
    }

    public function testRejectsAnEndThatIsNotAfterTheStart(): void
    {
        $this->expectException(InvalidValue::class);

        ValidityPeriod::between(self::at('2026-12-01 10:00'), self::at('2026-12-01 10:00'));
    }

    public function testIsStillValidAtItsLastMoment(): void
    {
        $period = ValidityPeriod::between(self::at('2026-12-01 10:00'), self::at('2026-12-23 23:59'));

        self::assertFalse($period->hasEndedAt(self::at('2026-12-23 23:59')));
        self::assertTrue($period->hasEndedAt(self::at('2026-12-24 00:00')));
    }

    public function testCanBeExtendedUpToThirtyDaysFromItsStart(): void
    {
        $period = ValidityPeriod::between(self::at('2026-12-01 10:00'), self::at('2026-12-10 10:00'));

        $extended = $period->extendedTo(self::at('2026-12-31 10:00'));

        self::assertEquals(self::at('2026-12-01 10:00'), $extended->startsAt);
        self::assertEquals(self::at('2026-12-31 10:00'), $extended->endsAt);
    }

    public function testCannotBeExtendedBeyondThirtyDaysFromItsStart(): void
    {
        $period = ValidityPeriod::between(self::at('2026-12-01 10:00'), self::at('2026-12-10 10:00'));

        $this->expectException(InvalidValue::class);

        $period->extendedTo(self::at('2027-01-01 10:00'));
    }

    public function testAnExtensionMustEndLater(): void
    {
        $period = ValidityPeriod::between(self::at('2026-12-01 10:00'), self::at('2026-12-10 10:00'));

        $this->expectException(InvalidValue::class);

        $period->extendedTo(self::at('2026-12-10 10:00'));
    }

    private static function at(string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable($time, new \DateTimeZone('Europe/Berlin'));
    }
}
