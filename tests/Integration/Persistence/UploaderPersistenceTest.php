<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Integration\Persistence;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Fotokoha\Domain\Shared\FolderName;
use Fotokoha\Domain\Upload\FileStatus;
use Fotokoha\Domain\Upload\MediaType;
use Fotokoha\Domain\Upload\UploadedFile;
use Fotokoha\Domain\Upload\UploadedFileId;
use Fotokoha\Domain\Uploader\SessionTokenHash;
use Fotokoha\Domain\Uploader\UploaderSession;
use Fotokoha\Domain\Uploader\UploaderSessionId;
use Fotokoha\Infrastructure\Persistence\Repository\DoctrineEventRepository;
use Fotokoha\Infrastructure\Persistence\Repository\DoctrinePendingUploadRepository;
use Fotokoha\Infrastructure\Persistence\Repository\DoctrineUploadedFileRepository;
use Fotokoha\Infrastructure\Persistence\Repository\DoctrineUploaderSessionRepository;

final class UploaderPersistenceTest extends DatabaseTestCase
{
    private DoctrineEventRepository $events;
    private DoctrineUploaderSessionRepository $sessions;
    private DoctrineUploadedFileRepository $files;
    private DoctrinePendingUploadRepository $pendingUploads;

    protected function setUp(): void
    {
        parent::setUp();

        $this->events = new DoctrineEventRepository($this->entityManager);
        $this->sessions = new DoctrineUploaderSessionRepository($this->entityManager);
        $this->files = new DoctrineUploadedFileRepository($this->entityManager);
        $this->pendingUploads = new DoctrinePendingUploadRepository($this->entityManager);
    }

    public function testASessionSurvivesTheRoundTripWithItsConsent(): void
    {
        $event = self::event();
        $event->reviseRightsDeclaration('Second wording.');
        $this->events->save($event);
        $this->sessions->save(self::session(1, $event));

        // A later revision must not touch what the uploader agreed to.
        $event->reviseRightsDeclaration('Third wording.');
        $this->events->save($event);
        $this->forgetLoadedObjects();

        $loaded = $this->sessions->ofId(UploaderSessionId::fromString(self::uuid(101)));

        self::assertNotNull($loaded);
        self::assertTrue($loaded->eventId()->equals($event->id()));
        self::assertSame('Anna Müller 1', $loaded->displayName()->value);
        self::assertSame('anna-mueller_0001', $loaded->folder()->value);
        self::assertTrue($loaded->attributionRequested());
        self::assertTrue($loaded->isAuthenticatedBy(self::sessionToken(1)));
        self::assertFalse($loaded->isAuthenticatedBy(self::sessionToken(2)));
        self::assertEquals(self::at('2026-12-07 18:30:05'), $loaded->startedAt());
        self::assertEquals(self::at('2026-12-07 18:30:00'), $loaded->consent()->givenAt);
        self::assertSame('Second wording.', $loaded->consent()->declaration->text);
        self::assertSame(2, $loaded->consent()->declaration->version);
    }

    public function testOnlyTheHashOfTheSessionTokenReachesTheDatabase(): void
    {
        $event = self::event();
        $this->events->save($event);
        $this->sessions->save(self::session(1, $event));

        $row = $this->entityManager->getConnection()->fetchAssociative('SELECT * FROM uploader_sessions');

        self::assertIsArray($row);
        self::assertSame(hash('sha256', self::sessionToken(1)), $row['token_hash']);
        self::assertNotContains(self::sessionToken(1), $row);
    }

    public function testFindsSessionsByTokenHashFolderAndEvent(): void
    {
        $summer = self::event(1);
        $christmas = self::event(2);
        $this->events->save($summer);
        $this->events->save($christmas);
        $this->sessions->save(self::session(2, $summer, '2026-12-08 10:00:00'));
        $this->sessions->save(self::session(1, $summer, '2026-12-07 10:00:00'));
        $this->sessions->save(self::session(3, $christmas));
        $this->forgetLoadedObjects();

        self::assertSame(
            'Anna Müller 3',
            $this->sessions->ofTokenHash(SessionTokenHash::fromToken(self::sessionToken(3)))?->displayName()->value,
        );
        self::assertNull($this->sessions->ofTokenHash(SessionTokenHash::fromToken(self::sessionToken(9))));

        $folder = FolderName::fromString('anna-mueller_0001');
        self::assertNotNull($this->sessions->ofEventAndFolder($summer->id(), $folder));
        self::assertNull($this->sessions->ofEventAndFolder($christmas->id(), $folder));

        self::assertSame(
            ['Anna Müller 1', 'Anna Müller 2'],
            array_map(
                static fn (UploaderSession $session): string => $session->displayName()->value,
                $this->sessions->ofEvent($summer->id()),
            ),
        );
    }

    public function testTheDatabaseRefusesTwoSessionsWithTheSameFolderInOneEvent(): void
    {
        $event = self::event();
        $this->events->save($event);
        $this->sessions->save(self::session(1, $event));
        $this->sessions->save(self::session(2, $event));

        $this->expectException(UniqueConstraintViolationException::class);

        $this->entityManager->getConnection()->executeStatement(
            "UPDATE uploader_sessions SET folder = 'anna-mueller_0001' WHERE id = ?",
            [self::uuid(102)],
        );
    }

    public function testAFileSurvivesTheRoundTripIncludingItsStatus(): void
    {
        $event = self::event();
        $session = self::session(1, $event);
        $file = self::file(1, $session, 2 * 1024 ** 3);
        $this->events->save($event);
        $this->sessions->save($session);
        $this->files->save($file);
        $this->forgetLoadedObjects();

        $loaded = $this->files->ofId(UploadedFileId::fromString(self::uuid(201)));

        self::assertNotNull($loaded);
        self::assertTrue($loaded->sessionId()->equals($session->id()));
        self::assertSame('Foto 1 (Größe).JPG', $loaded->originalName()->value);
        self::assertSame('Foto_1_Groesse.jpg', $loaded->storedName()->value());
        self::assertSame(2 * 1024 ** 3, $loaded->size()->bytes);
        self::assertSame(MediaType::Jpeg, $loaded->mediaType());
        self::assertSame(hash('sha256', 'picture 1'), $loaded->hash()->value);
        self::assertEquals(self::at('2026-12-07 18:31:00'), $loaded->uploadedAt());
        self::assertSame(FileStatus::Stored, $loaded->status());
        self::assertNull($loaded->statusChangedAt());

        $loaded->markCollected(self::at('2026-12-20 08:00:00'));
        $this->files->save($loaded);
        $this->forgetLoadedObjects();

        $reloaded = $this->files->ofId($file->id());

        self::assertSame(FileStatus::Collected, $reloaded?->status());
        self::assertEquals(self::at('2026-12-20 08:00:00'), $reloaded->statusChangedAt());
    }

    public function testListsFilesOfASessionAndOfAnEventOldestFirst(): void
    {
        $summer = self::event(1);
        $christmas = self::event(2);
        $anna = self::session(1, $summer);
        $ben = self::session(2, $summer);
        $carla = self::session(3, $christmas);
        $this->events->save($summer);
        $this->events->save($christmas);
        $this->sessions->save($anna);
        $this->sessions->save($ben);
        $this->sessions->save($carla);
        $this->files->save(self::file(1, $anna, uploadedAt: '2026-12-07 12:00:00'));
        $this->files->save(self::file(2, $ben, uploadedAt: '2026-12-07 11:00:00'));
        $this->files->save(self::file(3, $anna, uploadedAt: '2026-12-07 10:00:00'));
        $this->files->save(self::file(4, $carla));
        $this->forgetLoadedObjects();

        self::assertSame([203, 201], $this->numbersOf($this->files->ofSession($anna->id())));
        self::assertSame([203, 202, 201], $this->numbersOf($this->files->ofEvent($summer->id())));
        self::assertSame([204], $this->numbersOf($this->files->ofEvent($christmas->id())));
        self::assertSame([], $this->files->ofSession(UploaderSessionId::fromString(self::uuid(199))));
    }

    public function testSumsOnlyFilesThatStillOccupyStorage(): void
    {
        $summer = self::event(1);
        $christmas = self::event(2);
        $anna = self::session(1, $summer);
        $ben = self::session(2, $summer);
        $carla = self::session(3, $christmas);
        $deleted = self::file(2, $anna, 20);
        $deleted->deleteByUploader(self::at('2026-12-07 19:00:00'));
        $collected = self::file(3, $anna, 300);
        $collected->markCollected(self::at('2026-12-20 08:00:00'));

        $this->events->save($summer);
        $this->events->save($christmas);
        $this->sessions->save($anna);
        $this->sessions->save($ben);
        $this->sessions->save($carla);
        $this->files->save(self::file(1, $anna, 1));
        $this->files->save($deleted);
        $this->files->save($collected);
        $this->files->save(self::file(4, $anna, 4000));
        $this->files->save(self::file(5, $ben, 50_000));
        $this->files->save(self::file(6, $carla, 600_000));

        self::assertSame(4001, $this->files->storedBytesOfSession($anna->id())->bytes);
        self::assertSame(54_001, $this->files->storedBytesOfEvent($summer->id())->bytes);
        self::assertSame(600_000, $this->files->storedBytesOfEvent($christmas->id())->bytes);
        self::assertSame(0, $this->files->storedBytesOfSession(UploaderSessionId::fromString(self::uuid(199)))->bytes);
    }

    public function testSumsBeyondFourGibibytes(): void
    {
        $event = self::event();
        $session = self::session(1, $event);
        $this->events->save($event);
        $this->sessions->save($session);

        for ($number = 1; $number <= 5; ++$number) {
            $this->files->save(self::file($number, $session, 2 * 1024 ** 3));
        }

        self::assertSame(10 * 1024 ** 3, $this->files->storedBytesOfSession($session->id())->bytes);
    }

    public function testAPendingUploadSurvivesTheRoundTripWithItsProgress(): void
    {
        $event = self::event();
        $session = self::session(1, $event);
        $upload = self::pendingUpload(1, $session, 10_000_000);
        $this->events->save($event);
        $this->sessions->save($session);
        $this->pendingUploads->save($upload);

        $upload->advanceBy(\Fotokoha\Domain\Shared\ByteSize::fromMebibytes(5));
        $this->pendingUploads->save($upload);
        $this->forgetLoadedObjects();

        $loaded = $this->pendingUploads->ofId($upload->id());

        self::assertNotNull($loaded);
        self::assertTrue($loaded->belongsTo($session->id()));
        self::assertTrue($loaded->eventId()->equals($event->id()));
        self::assertSame('video-1.mov', $loaded->originalName()->value);
        self::assertSame(10_000_000, $loaded->announcedSize()->bytes);
        self::assertSame(5 * 1024 ** 2, $loaded->offset()->bytes);
        self::assertEquals(self::at('2026-12-07 18:40:00'), $loaded->createdAt());
        self::assertFalse($loaded->isComplete());
    }

    public function testSumsAndRemovesPendingUploads(): void
    {
        $summer = self::event(1);
        $christmas = self::event(2);
        $anna = self::session(1, $summer);
        $ben = self::session(2, $summer);
        $carla = self::session(3, $christmas);
        $first = self::pendingUpload(1, $anna, 10, '2026-12-07 10:00:00');
        $this->events->save($summer);
        $this->events->save($christmas);
        $this->sessions->save($anna);
        $this->sessions->save($ben);
        $this->sessions->save($carla);
        $this->pendingUploads->save(self::pendingUpload(2, $anna, 200, '2026-12-07 11:00:00'));
        $this->pendingUploads->save($first);
        $this->pendingUploads->save(self::pendingUpload(3, $ben, 3000));
        $this->pendingUploads->save(self::pendingUpload(4, $carla, 40_000));

        self::assertSame(210, $this->pendingUploads->announcedBytesOfSession($anna->id())->bytes);
        self::assertSame(3210, $this->pendingUploads->announcedBytesOfEvent($summer->id())->bytes);
        self::assertSame(
            ['video-1.mov', 'video-2.mov', 'video-3.mov', 'video-4.mov'],
            array_map(static fn ($upload): string => $upload->originalName()->value, $this->pendingUploads->all()),
        );

        $this->pendingUploads->remove($first);
        $this->forgetLoadedObjects();

        self::assertNull($this->pendingUploads->ofId($first->id()));
        self::assertSame(200, $this->pendingUploads->announcedBytesOfSession($anna->id())->bytes);
        self::assertCount(3, $this->pendingUploads->all());
    }

    /**
     * @param list<UploadedFile> $files
     *
     * @return list<int>
     */
    private function numbersOf(array $files): array
    {
        return array_map(
            static fn (UploadedFile $file): int => (int) hexdec(substr($file->id()->value, -12)),
            $files,
        );
    }
}
