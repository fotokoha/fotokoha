<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Persistence\Repository;

use Doctrine\ORM\EntityManagerInterface;
use Fotokoha\Application\Port\PendingUploadRepository;
use Fotokoha\Application\Upload\PendingUpload;
use Fotokoha\Application\Upload\PendingUploadId;
use Fotokoha\Domain\Event\EventId;
use Fotokoha\Domain\Shared\ByteSize;
use Fotokoha\Domain\Uploader\UploaderSessionId;

final readonly class DoctrinePendingUploadRepository implements PendingUploadRepository
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function save(PendingUpload $upload): void
    {
        $this->entityManager->persist($upload);
        $this->entityManager->flush();
    }

    public function ofId(PendingUploadId $id): ?PendingUpload
    {
        return $this->entityManager->find(PendingUpload::class, $id);
    }

    public function remove(PendingUpload $upload): void
    {
        $this->entityManager->remove($upload);
        $this->entityManager->flush();
    }

    public function all(): array
    {
        return $this->entityManager->getRepository(PendingUpload::class)->findBy([], ['createdAt' => 'ASC', 'id' => 'ASC']);
    }

    public function announcedBytesOfSession(UploaderSessionId $sessionId): ByteSize
    {
        $sum = $this->entityManager->createQuery(\sprintf(
            'SELECT COALESCE(SUM(u.announcedSize), 0) FROM %s u WHERE u.sessionId = :sessionId',
            PendingUpload::class,
        ))
            ->setParameter('sessionId', $sessionId, 'uploader_session_id')
            ->getSingleScalarResult();

        return ByteSize::fromBytes((int) $sum);
    }

    public function announcedBytesOfEvent(EventId $eventId): ByteSize
    {
        $sum = $this->entityManager->createQuery(\sprintf(
            'SELECT COALESCE(SUM(u.announcedSize), 0) FROM %s u WHERE u.eventId = :eventId',
            PendingUpload::class,
        ))
            ->setParameter('eventId', $eventId, 'event_id')
            ->getSingleScalarResult();

        return ByteSize::fromBytes((int) $sum);
    }
}
