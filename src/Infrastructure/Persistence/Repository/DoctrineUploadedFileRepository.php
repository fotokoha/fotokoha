<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Persistence\Repository;

use Doctrine\ORM\EntityManagerInterface;
use Fotokoha\Application\Port\UploadedFileRepository;
use Fotokoha\Domain\Event\EventId;
use Fotokoha\Domain\Shared\ByteSize;
use Fotokoha\Domain\Upload\FileStatus;
use Fotokoha\Domain\Upload\UploadedFile;
use Fotokoha\Domain\Upload\UploadedFileId;
use Fotokoha\Domain\Uploader\UploaderSession;
use Fotokoha\Domain\Uploader\UploaderSessionId;

final readonly class DoctrineUploadedFileRepository implements UploadedFileRepository
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function save(UploadedFile $file): void
    {
        $this->entityManager->persist($file);
        $this->entityManager->flush();
    }

    public function ofId(UploadedFileId $id): ?UploadedFile
    {
        return $this->entityManager->find(UploadedFile::class, $id);
    }

    public function removeOfSession(UploaderSessionId $sessionId): void
    {
        foreach ($this->ofSession($sessionId) as $file) {
            $this->entityManager->remove($file);
        }

        $this->entityManager->flush();
    }

    public function ofSession(UploaderSessionId $sessionId): array
    {
        return $this->entityManager->getRepository(UploadedFile::class)->findBy(
            ['sessionId' => $sessionId],
            ['uploadedAt' => 'ASC', 'id' => 'ASC'],
        );
    }

    public function ofEvent(EventId $eventId): array
    {
        /** @var list<UploadedFile> $files */
        $files = $this->entityManager->createQuery(\sprintf(
            'SELECT f FROM %s f JOIN %s s WITH s.id = f.sessionId
             WHERE s.eventId = :eventId
             ORDER BY f.uploadedAt ASC, f.id ASC',
            UploadedFile::class,
            UploaderSession::class,
        ))
            ->setParameter('eventId', $eventId, 'event_id')
            ->getResult();

        return $files;
    }

    public function storedBytesOfSession(UploaderSessionId $sessionId): ByteSize
    {
        $sum = $this->entityManager->createQuery(\sprintf(
            'SELECT COALESCE(SUM(f.size), 0) FROM %s f WHERE f.sessionId = :sessionId AND f.status = :status',
            UploadedFile::class,
        ))
            ->setParameter('sessionId', $sessionId, 'uploader_session_id')
            ->setParameter('status', FileStatus::Stored)
            ->getSingleScalarResult();

        return ByteSize::fromBytes((int) $sum);
    }

    public function storedBytesOfEvent(EventId $eventId): ByteSize
    {
        $sum = $this->entityManager->createQuery(\sprintf(
            'SELECT COALESCE(SUM(f.size), 0) FROM %s f JOIN %s s WITH s.id = f.sessionId
             WHERE s.eventId = :eventId AND f.status = :status',
            UploadedFile::class,
            UploaderSession::class,
        ))
            ->setParameter('eventId', $eventId, 'event_id')
            ->setParameter('status', FileStatus::Stored)
            ->getSingleScalarResult();

        return ByteSize::fromBytes((int) $sum);
    }
}
