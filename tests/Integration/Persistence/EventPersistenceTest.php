<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Integration\Persistence;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Fotokoha\Domain\Event\EventId;
use Fotokoha\Domain\Event\EventStatus;
use Fotokoha\Domain\Event\LinkToken;
use Fotokoha\Domain\Shared\ByteSize;
use Fotokoha\Domain\Shared\FolderName;
use Fotokoha\Domain\Shared\StorageLimit;
use Fotokoha\Infrastructure\Persistence\Repository\DoctrineEventRepository;

final class EventPersistenceTest extends DatabaseTestCase
{
    private DoctrineEventRepository $events;

    protected function setUp(): void
    {
        parent::setUp();

        $this->events = new DoctrineEventRepository($this->entityManager);
    }

    public function testAnEventSurvivesTheRoundTripUnchanged(): void
    {
        $this->events->save(self::event());
        $this->forgetLoadedObjects();

        $loaded = $this->events->ofId(EventId::fromString(self::uuid(1)));

        self::assertNotNull($loaded);
        self::assertSame('Sommerfest 1', $loaded->title());
        self::assertSame('2026-12-05', $loaded->date()->format('Y-m-d'));
        self::assertSame('2026-12-05_fest-1', $loaded->folder()->value);
        self::assertSame('LinkToken0000000000001', $loaded->linkToken()->value);
        self::assertSame(EventStatus::Open, $loaded->status());
        self::assertEquals(self::at('2026-12-06 09:00'), $loaded->validity()->startsAt);
        self::assertEquals(self::at('2026-12-23 23:59'), $loaded->validity()->endsAt);
        self::assertSame(50 * 1024 ** 3, $loaded->totalLimit()->maximum->bytes);
        self::assertSame('I grant the club the right to use my pictures.', $loaded->rightsDeclaration()->text);
        self::assertSame(1, $loaded->rightsDeclaration()->version);
    }

    public function testChangesToAnEventAreStored(): void
    {
        $event = self::event();
        $this->events->save($event);

        $event->rename('Sommerfest 2026');
        $event->reviseRightsDeclaration('New wording with ümläuts and 🎉.');
        $event->changeTotalLimit(StorageLimit::of(ByteSize::fromGibibytes(3)));
        $event->extendValidityUntil(self::at('2027-01-05 09:00'));
        $event->close();
        $this->events->save($event);
        $this->forgetLoadedObjects();

        $loaded = $this->events->ofId($event->id());

        self::assertNotNull($loaded);
        self::assertSame('Sommerfest 2026', $loaded->title());
        self::assertSame('New wording with ümläuts and 🎉.', $loaded->rightsDeclaration()->text);
        self::assertSame(2, $loaded->rightsDeclaration()->version);
        self::assertSame(3 * 1024 ** 3, $loaded->totalLimit()->maximum->bytes);
        self::assertEquals(self::at('2027-01-05 09:00'), $loaded->validity()->endsAt);
        self::assertSame(EventStatus::Closed, $loaded->status());
    }

    public function testMomentsAreStoredIndependentlyOfTheirTimezone(): void
    {
        $this->events->save(self::event());

        $stored = $this->entityManager->getConnection()->fetchOne('SELECT valid_until FROM events');

        // 23:59 in Berlin (UTC+1 in December) is 22:59 UTC.
        self::assertSame('2026-12-23 22:59:00', $stored);
    }

    public function testFindsAnEventByItsLinkTokenCaseSensitively(): void
    {
        $this->events->save(self::event(1));
        $this->events->save(self::event(2));
        $this->forgetLoadedObjects();

        self::assertSame(
            'Sommerfest 2',
            $this->events->ofLinkToken(LinkToken::fromString('LinkToken0000000000002'))?->title(),
        );
        self::assertNull($this->events->ofLinkToken(LinkToken::fromString('linktoken0000000000002')));
        self::assertNull($this->events->ofLinkToken(LinkToken::fromString('LinkToken0000000000009')));
    }

    public function testFindsAnEventByItsFolder(): void
    {
        $this->events->save(self::event(1));
        $this->forgetLoadedObjects();

        self::assertNotNull($this->events->ofFolder(FolderName::fromString('2026-12-05_fest-1')));
        self::assertNull($this->events->ofFolder(FolderName::fromString('2026-12-05_fest-2')));
        self::assertNull($this->events->ofId(EventId::fromString(self::uuid(99))));
    }

    public function testListsAllEventsNewestFirst(): void
    {
        $this->events->save(self::event(1, '2026-11-01'));
        $this->events->save(self::event(2, '2026-12-12'));
        $this->events->save(self::event(3, '2026-12-05'));
        $this->forgetLoadedObjects();

        self::assertSame(
            ['Sommerfest 2', 'Sommerfest 3', 'Sommerfest 1'],
            array_map(static fn ($event): string => $event->title(), $this->events->all()),
        );
    }

    public function testTheDatabaseRefusesASecondEventWithTheSameFolder(): void
    {
        $this->events->save(self::event(1));

        $this->entityManager->getConnection()->executeStatement(
            "UPDATE events SET folder = 'shared' WHERE id = ?",
            [self::uuid(1)],
        );
        $this->events->save(self::event(2));

        $this->expectException(UniqueConstraintViolationException::class);

        $this->entityManager->getConnection()->executeStatement(
            "UPDATE events SET folder = 'shared' WHERE id = ?",
            [self::uuid(2)],
        );
    }
}
