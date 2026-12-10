<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Unit\Application;

use Fotokoha\Application\Exception\Conflict;
use Fotokoha\Application\Exception\NotFound;
use Fotokoha\Application\UseCase\Event\CloseEvent;
use Fotokoha\Application\UseCase\Event\CloseEventHandler;
use Fotokoha\Application\UseCase\Event\ListEventOverviewsHandler;
use Fotokoha\Application\UseCase\Event\ReviseEvent;
use Fotokoha\Application\UseCase\Event\ReviseEventHandler;
use Fotokoha\Domain\Event\EventStatus;
use Fotokoha\Domain\Shared\InvalidValue;

final class EventUseCasesTest extends ApplicationTestCase
{
    private const UNKNOWN_ID = '99999999-0000-4000-8000-000000000000';

    public function testCreatesAnOpenEventWithAFreshLink(): void
    {
        $event = $this->createEvent();

        self::assertSame('Sommerfest', $event->title());
        self::assertSame(self::EVENT_FOLDER, $event->folder()->value);
        self::assertSame(EventStatus::Open, $event->status());
        self::assertEquals($this->clock->now(), $event->validity()->startsAt);
        self::assertEquals($this->at('2026-12-23 23:59'), $event->validity()->endsAt);
        self::assertSame(50 * self::GIBIBYTE, $event->totalLimit()->maximum->bytes);
        self::assertSame($event, $this->events->ofLinkToken($event->linkToken()));
    }

    public function testEveryEventGetsItsOwnLink(): void
    {
        $first = $this->createEvent('2026-12-05_sommerfest');
        $second = $this->createEvent('2026-12-12_weihnachtsfeier');

        self::assertFalse($first->linkToken()->equals($second->linkToken()));
    }

    public function testTheFolderOfANewEventIsPreparedInTheStorageTarget(): void
    {
        $this->createEvent();

        self::assertSame([self::EVENT_FOLDER], $this->storage->eventFolders());
    }

    public function testNoEventIsCreatedWhenTheStorageTargetCannotBeWritten(): void
    {
        $this->storage->refusesWriting();

        try {
            $this->createEvent();
            self::fail('The event was created although nobody could upload to it.');
        } catch (Conflict $error) {
            self::assertEquals(Conflict::storageNotWritable(), $error);
        }

        self::assertSame([], $this->events->all());
    }

    public function testSuggestsAFolderFromDateAndTitleThatIsStillFree(): void
    {
        $suggest = new \Fotokoha\Application\UseCase\Event\SuggestEventFolderHandler($this->events);
        $date = $this->at('2026-12-05 00:00');

        self::assertSame('2026-12-05_sommerfest', $suggest($date, 'Sommerfest'));
        self::assertSame('2026-12-05_weihnachtsfeier-der-jugend', $suggest($date, ' Weihnachtsfeier der Jugend '));
        self::assertSame('2026-12-05', $suggest($date, '🎉'), 'A title without usable characters leaves the date.');
        self::assertNull($suggest($date, '   '));
        self::assertLessThanOrEqual(100, \strlen((string) $suggest($date, str_repeat('Jahreshauptversammlung ', 10))));

        $this->createEvent('2026-12-05_sommerfest');
        self::assertSame('2026-12-05_sommerfest-2', $suggest($date, 'Sommerfest'));

        $this->createEvent('2026-12-05_sommerfest-2', title: 'Sommerfest 2');
        self::assertSame('2026-12-05_sommerfest-3', $suggest($date, 'Sommerfest'));
    }

    public function testTwoEventsCannotShareAFolder(): void
    {
        $this->createEvent();

        $this->expectExceptionObject(Conflict::folderInUse());

        $this->createEvent();
    }

    public function testRejectsAnUnsafeFolder(): void
    {
        $this->expectException(InvalidValue::class);

        $this->createEvent('../outside');
    }

    public function testRejectsAValidityOfMoreThanThirtyDays(): void
    {
        $this->expectException(InvalidValue::class);

        $this->createEvent(validUntil: '2027-01-05 09:01');
    }

    public function testRevisesOnlyTheGivenSettings(): void
    {
        $event = $this->createEvent();
        $handler = new ReviseEventHandler($this->events);

        $handler(new ReviseEvent($event->id()->value, title: 'Sommerfest 2026'));

        self::assertSame('Sommerfest 2026', $event->title());
        self::assertSame(1, $event->rightsDeclaration()->version);
        self::assertSame(50 * self::GIBIBYTE, $event->totalLimit()->maximum->bytes);

        $handler(new ReviseEvent(
            $event->id()->value,
            totalLimitBytes: self::GIBIBYTE,
            rightsDeclarationText: 'New wording.',
            validUntil: $this->at('2027-01-05 09:00'),
        ));

        self::assertSame('Sommerfest 2026', $event->title());
        self::assertSame(self::GIBIBYTE, $event->totalLimit()->maximum->bytes);
        self::assertSame(2, $event->rightsDeclaration()->version);
        self::assertEquals($this->at('2027-01-05 09:00'), $event->validity()->endsAt);
    }

    public function testRevisingAnUnknownEventFails(): void
    {
        $this->expectExceptionObject(NotFound::event());

        (new ReviseEventHandler($this->events))(new ReviseEvent(self::UNKNOWN_ID, title: 'x'));
    }

    public function testClosesAnEventEarly(): void
    {
        $event = $this->createEvent();

        (new CloseEventHandler($this->events))(new CloseEvent($event->id()->value));

        self::assertSame(EventStatus::Closed, $event->status());
        self::assertFalse($event->acceptsUploadsAt($this->clock->now()));
    }

    public function testClosingAnUnknownEventFails(): void
    {
        $this->expectExceptionObject(NotFound::event());

        (new CloseEventHandler($this->events))(new CloseEvent(self::UNKNOWN_ID));
    }

    public function testTheOverviewCountsUploadersFilesAndStorage(): void
    {
        $event = $this->createEvent();
        $this->createEvent('2026-12-12_weihnachtsfeier', title: 'Weihnachtsfeier');
        $anna = $this->startSession($event, 'Anna Müller');
        $ben = $this->startSession($event, 'Ben');
        $this->upload($anna, 'a.jpg', '12345');
        $this->upload($anna, 'b.jpg', '123');
        $this->upload($ben, 'c.jpg', '12');

        [$summer, $christmas] = $this->overviews();

        self::assertSame('Sommerfest', $summer->event->title());
        self::assertTrue($summer->acceptingUploads);
        self::assertSame(2, $summer->uploaders);
        self::assertSame(3, $summer->storedFiles);
        self::assertSame(0, $summer->collectedFiles);
        self::assertSame(10, $summer->storedBytes->bytes);

        self::assertSame('Weihnachtsfeier', $christmas->event->title());
        self::assertSame(0, $christmas->uploaders);
        self::assertSame(0, $christmas->storedFiles);
        self::assertTrue($christmas->storedBytes->isZero());
    }

    public function testTheOverviewNoticesFilesTheAdminHasCollected(): void
    {
        $event = $this->createEvent();
        $anna = $this->startSession($event);
        $this->upload($anna, 'a.jpg', '12345');
        $this->upload($anna, 'b.jpg', '123');

        $this->storage->collect($this->folderOf($anna).'/a.jpg');
        $this->clock->advance('P20D');

        [$overview] = $this->overviews();

        self::assertFalse($overview->acceptingUploads);
        self::assertSame(1, $overview->storedFiles);
        self::assertSame(1, $overview->collectedFiles);
        self::assertSame(3, $overview->storedBytes->bytes);
    }

    /**
     * @return list<\Fotokoha\Application\UseCase\Event\EventOverview>
     */
    private function overviews(): array
    {
        return (new ListEventOverviewsHandler(
            $this->events,
            $this->sessions,
            $this->files,
            $this->collectionDetector,
            $this->clock,
        ))();
    }
}
