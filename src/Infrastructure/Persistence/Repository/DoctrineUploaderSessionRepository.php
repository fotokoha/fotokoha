<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Persistence\Repository;

use Doctrine\ORM\EntityManagerInterface;
use Fotokoha\Application\Port\UploaderSessionRepository;
use Fotokoha\Domain\Event\EventId;
use Fotokoha\Domain\Shared\FolderName;
use Fotokoha\Domain\Uploader\SessionTokenHash;
use Fotokoha\Domain\Uploader\UploaderSession;
use Fotokoha\Domain\Uploader\UploaderSessionId;

final readonly class DoctrineUploaderSessionRepository implements UploaderSessionRepository
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function save(UploaderSession $session): void
    {
        $this->entityManager->persist($session);
        $this->entityManager->flush();
    }

    public function ofId(UploaderSessionId $id): ?UploaderSession
    {
        return $this->entityManager->find(UploaderSession::class, $id);
    }

    public function ofTokenHash(SessionTokenHash $hash): ?UploaderSession
    {
        return $this->entityManager->getRepository(UploaderSession::class)->findOneBy(['tokenHash' => $hash]);
    }

    public function ofEventAndFolder(EventId $eventId, FolderName $folder): ?UploaderSession
    {
        return $this->entityManager->getRepository(UploaderSession::class)->findOneBy([
            'eventId' => $eventId,
            'folder' => $folder,
        ]);
    }

    public function remove(UploaderSession $session): void
    {
        $this->entityManager->remove($session);
        $this->entityManager->flush();
    }

    public function ofEvent(EventId $eventId): array
    {
        return $this->entityManager->getRepository(UploaderSession::class)->findBy(
            ['eventId' => $eventId],
            ['startedAt' => 'ASC', 'id' => 'ASC'],
        );
    }
}
