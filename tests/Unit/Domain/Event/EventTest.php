<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Unit\Domain\Event;

use Fotokoha\Domain\Event\Event;
use Fotokoha\Domain\Event\EventId;
use Fotokoha\Domain\Event\EventIsClosed;
use Fotokoha\Domain\Event\EventStatus;
use Fotokoha\Domain\Event\LinkToken;
use Fotokoha\Domain\Event\RightsDeclaration;
use Fotokoha\Domain\Event\UploadsNotAccepted;
use Fotokoha\Domain\Shared\ByteSize;
use Fotokoha\Domain\Shared\FolderName;
use Fotokoha\Domain\Shared\InvalidValue;
use Fotokoha\Domain\Shared\LimitExceeded;
use Fotokoha\Domain\Shared\LimitScope;
use Fotokoha\Domain\Shared\StorageLimit;
use PHPUnit\Framework\TestCase;

final class EventTest extends TestCase
{
    public function testIsOpenAndValidFromCreationOn(): void
    {
        $event = self::event();

        self::assertSame('Sommerfest', $event->title());
        self::assertSame(EventStatus::Open, $event->status());
        self::assertSame('2026-12-05_sommerfest', $event->folder()->value);
        self::assertSame('Xk3_aB-9dEfGhIjKlMnOpQ', $event->linkToken()->value);
        self::assertSame(1, $event->rightsDeclaration()->version);
        self::assertSame('018f4e2a-7b1c-7d3e-9a4f-1234567890ab', $event->id()->value);
        self::assertEquals(self::at('2026-12-05 00:00'), $event->date());
        self::assertEquals(self::at('2026-12-06 09:00'), $event->validity()->startsAt);
        self::assertEquals(self::at('2026-12-23 23:59'), $event->validity()->endsAt);
        self::assertTrue($event->acceptsUploadsAt(self::at('2026-12-06 09:00')));
    }

    public function testValidityIsLimitedToThirtyDaysFromCreation(): void
    {
        $this->expectException(InvalidValue::class);

        self::event(validUntil: '2027-01-05 09:01');
    }

    public function testRejectsAnEmptyTitle(): void
    {
        $this->expectException(InvalidValue::class);

        self::event(title: '   ');
    }

    public function testRejectsAnOverlongTitle(): void
    {
        $this->expectException(InvalidValue::class);

        self::event(title: str_repeat('x', 151));
    }

    public function testCanBeRenamed(): void
    {
        $event = self::event();

        $event->rename('  Sommerfest 2026 ');

        self::assertSame('Sommerfest 2026', $event->title());
    }

    public function testStopsAcceptingUploadsAfterItsValidity(): void
    {
        $event = self::event();

        self::assertTrue($event->acceptsUploadsAt(self::at('2026-12-23 23:59')));
        self::assertFalse($event->acceptsUploadsAt(self::at('2026-12-24 00:00')));

        $this->expectExceptionObject(UploadsNotAccepted::becauseExpired());

        $event->assertAcceptsUploadsAt(self::at('2026-12-24 00:00'));
    }

    public function testStopsAcceptingUploadsWhenClosedEarly(): void
    {
        $event = self::event();

        $event->close();

        self::assertSame(EventStatus::Closed, $event->status());
        self::assertFalse($event->acceptsUploadsAt(self::at('2026-12-07 12:00')));

        $this->expectExceptionObject(UploadsNotAccepted::becauseClosed());

        $event->assertAcceptsUploadsAt(self::at('2026-12-07 12:00'));
    }

    public function testAcceptsUploadsWithoutComplaintWhileOpenAndValid(): void
    {
        $event = self::event();

        $event->assertAcceptsUploadsAt(self::at('2026-12-07 12:00'));

        $this->expectNotToPerformAssertions();
    }

    public function testValidityCanBeExtendedUpToTheThirtyDayBoundary(): void
    {
        $event = self::event();

        $event->extendValidityUntil(self::at('2027-01-05 09:00'));

        self::assertTrue($event->acceptsUploadsAt(self::at('2027-01-05 09:00')));
    }

    public function testValidityCannotBeExtendedBeyondTheThirtyDayBoundary(): void
    {
        $event = self::event();

        $this->expectException(InvalidValue::class);

        $event->extendValidityUntil(self::at('2027-01-05 09:01'));
    }

    public function testAClosedEventCannotBeExtended(): void
    {
        $event = self::event();
        $event->close();

        $this->expectException(EventIsClosed::class);

        $event->extendValidityUntil(self::at('2026-12-30 09:00'));
    }

    public function testRevisingTheRightsDeclarationRaisesItsVersion(): void
    {
        $event = self::event();

        $event->reviseRightsDeclaration('New wording.');

        self::assertSame(2, $event->rightsDeclaration()->version);
        self::assertSame('New wording.', $event->rightsDeclaration()->text);
    }

    public function testAClosedEventKeepsItsRightsDeclaration(): void
    {
        $event = self::event();
        $event->close();

        $this->expectException(EventIsClosed::class);

        $event->reviseRightsDeclaration('New wording.');
    }

    public function testEnforcesItsTotalLimit(): void
    {
        $event = self::event();

        $event->assertHasRoomFor(ByteSize::fromGibibytes(49), ByteSize::fromGibibytes(1));

        try {
            $event->assertHasRoomFor(ByteSize::fromGibibytes(49), ByteSize::fromGibibytes(1)->plus(ByteSize::fromBytes(1)));
            self::fail('The event limit was not enforced.');
        } catch (LimitExceeded $exception) {
            self::assertSame(LimitScope::Event, $exception->scope);
        }
    }

    public function testTheTotalLimitCanBeChangedWhileOpen(): void
    {
        $event = self::event();
        $smaller = StorageLimit::of(ByteSize::fromGibibytes(1));

        $event->changeTotalLimit($smaller);

        self::assertTrue($event->totalLimit()->equals($smaller));

        $event->close();
        $this->expectException(EventIsClosed::class);

        $event->changeTotalLimit(StorageLimit::of(ByteSize::fromGibibytes(2)));
    }

    private static function event(string $title = 'Sommerfest', string $validUntil = '2026-12-23 23:59'): Event
    {
        return Event::schedule(
            EventId::fromString('018f4e2a-7b1c-7d3e-9a4f-1234567890ab'),
            $title,
            self::at('2026-12-05 00:00'),
            FolderName::fromString('2026-12-05_sommerfest'),
            LinkToken::fromString('Xk3_aB-9dEfGhIjKlMnOpQ'),
            self::at($validUntil),
            StorageLimit::of(ByteSize::fromGibibytes(50)),
            RightsDeclaration::initial('I grant the club the right to use my pictures.'),
            self::at('2026-12-06 09:00'),
        );
    }

    private static function at(string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable($time, new \DateTimeZone('Europe/Berlin'));
    }
}
