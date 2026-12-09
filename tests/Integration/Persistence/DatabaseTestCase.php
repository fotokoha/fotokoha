<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Integration\Persistence;

use Doctrine\ORM\EntityManagerInterface;
use Fotokoha\Application\Upload\PendingUpload;
use Fotokoha\Application\Upload\PendingUploadId;
use Fotokoha\Domain\Event\Event;
use Fotokoha\Domain\Event\EventId;
use Fotokoha\Domain\Event\LinkToken;
use Fotokoha\Domain\Event\RightsDeclaration;
use Fotokoha\Domain\Shared\ByteSize;
use Fotokoha\Domain\Shared\FolderName;
use Fotokoha\Domain\Shared\StorageLimit;
use Fotokoha\Domain\Upload\FileHash;
use Fotokoha\Domain\Upload\MediaType;
use Fotokoha\Domain\Upload\OriginalFileName;
use Fotokoha\Domain\Upload\StoredFileName;
use Fotokoha\Domain\Upload\UploadedFile;
use Fotokoha\Domain\Upload\UploadedFileId;
use Fotokoha\Domain\Uploader\ConsentRecord;
use Fotokoha\Domain\Uploader\DisplayName;
use Fotokoha\Domain\Uploader\SessionTokenHash;
use Fotokoha\Domain\Uploader\UploaderSession;
use Fotokoha\Domain\Uploader\UploaderSessionId;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Runs against the real database of the test environment. The schema comes
 * from the migrations ("composer db:test"); every test starts with empty
 * tables.
 */
abstract class DatabaseTestCase extends KernelTestCase
{
    private const TABLES = ['uploaded_files', 'pending_uploads', 'uploader_sessions', 'events', 'admin_users', 'app_state'];

    protected EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        self::bootKernel();

        $registry = self::getContainer()->get('doctrine');
        $entityManager = $registry->getManager();
        \assert($entityManager instanceof EntityManagerInterface);
        $this->entityManager = $entityManager;

        foreach (self::TABLES as $table) {
            $this->entityManager->getConnection()->executeStatement('DELETE FROM '.$table);
        }
    }

    /**
     * Forgets all loaded objects, so the next read really comes from the database.
     */
    protected function forgetLoadedObjects(): void
    {
        $this->entityManager->clear();
    }

    protected static function uuid(int $number): string
    {
        return \sprintf('00000000-0000-4000-8000-%012x', $number);
    }

    protected static function at(string $time, string $timezone = 'Europe/Berlin'): \DateTimeImmutable
    {
        return new \DateTimeImmutable($time, new \DateTimeZone($timezone));
    }

    protected static function event(int $number = 1, string $date = '2026-12-05'): Event
    {
        return Event::schedule(
            EventId::fromString(self::uuid($number)),
            'Sommerfest '.$number,
            self::at($date.' 00:00'),
            FolderName::fromString($date.'_fest-'.$number),
            LinkToken::fromString(\sprintf('LinkToken%013d', $number)),
            self::at('2026-12-23 23:59'),
            StorageLimit::of(ByteSize::fromGibibytes(50)),
            RightsDeclaration::initial('I grant the club the right to use my pictures.'),
            self::at('2026-12-06 09:00'),
        );
    }

    protected static function session(int $number, Event $event, string $startedAt = '2026-12-07 18:30:05'): UploaderSession
    {
        return UploaderSession::start(
            UploaderSessionId::fromString(self::uuid(100 + $number)),
            $event->id(),
            DisplayName::fromString('Anna Müller '.$number),
            FolderName::forUploader('Anna Müller', \sprintf('%04x', $number)),
            SessionTokenHash::fromToken(self::sessionToken($number)),
            true,
            ConsentRecord::to($event->rightsDeclaration(), self::at('2026-12-07 18:30:00')),
            self::at($startedAt),
        );
    }

    protected static function sessionToken(int $number): string
    {
        return \sprintf('SessionToken%031d', $number);
    }

    protected static function file(
        int $number,
        UploaderSession $session,
        int $bytes = 1000,
        string $uploadedAt = '2026-12-07 18:31:00',
    ): UploadedFile {
        $original = OriginalFileName::fromString(\sprintf('Foto %d (Größe).JPG', $number));

        return UploadedFile::record(
            UploadedFileId::fromString(self::uuid(200 + $number)),
            $session->id(),
            $original,
            StoredFileName::fromOriginal($original, MediaType::Jpeg),
            ByteSize::fromBytes($bytes),
            MediaType::Jpeg,
            FileHash::fromHex(hash('sha256', 'picture '.$number)),
            self::at($uploadedAt),
        );
    }

    protected static function pendingUpload(
        int $number,
        UploaderSession $session,
        int $bytes = 1000,
        string $createdAt = '2026-12-07 18:40:00',
    ): PendingUpload {
        return PendingUpload::announce(
            PendingUploadId::fromString(self::uuid(300 + $number)),
            $session->id(),
            $session->eventId(),
            OriginalFileName::fromString(\sprintf('video-%d.mov', $number)),
            ByteSize::fromBytes($bytes),
            self::at($createdAt),
        );
    }
}
