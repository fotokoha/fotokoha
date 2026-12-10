<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Persistence\Repository;

use Doctrine\ORM\EntityManagerInterface;
use Fotokoha\Application\Port\EventRepository;
use Fotokoha\Domain\Event\Event;
use Fotokoha\Domain\Event\EventId;
use Fotokoha\Domain\Event\LinkToken;
use Fotokoha\Domain\Shared\FolderName;

final readonly class DoctrineEventRepository implements EventRepository
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function save(Event $event): void
    {
        $this->entityManager->persist($event);
        $this->entityManager->flush();
    }

    public function ofId(EventId $id): ?Event
    {
        return $this->entityManager->find(Event::class, $id);
    }

    public function ofLinkToken(LinkToken $token): ?Event
    {
        return $this->entityManager->getRepository(Event::class)->findOneBy(['linkToken' => $token]);
    }

    public function ofFolder(FolderName $folder): ?Event
    {
        return $this->entityManager->getRepository(Event::class)->findOneBy(['folder' => $folder]);
    }

    public function remove(Event $event): void
    {
        $this->entityManager->remove($event);
        $this->entityManager->flush();
    }

    public function all(): array
    {
        return $this->entityManager->getRepository(Event::class)->findBy([], ['date' => 'DESC', 'id' => 'ASC']);
    }
}
