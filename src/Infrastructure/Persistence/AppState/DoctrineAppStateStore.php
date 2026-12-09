<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Persistence\AppState;

use Doctrine\ORM\EntityManagerInterface;
use Fotokoha\Application\Port\AppStateStore;

final readonly class DoctrineAppStateStore implements AppStateStore
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function get(string $key): ?string
    {
        return $this->entityManager->find(AppStateEntry::class, $key)?->value();
    }

    public function set(string $key, string $value): void
    {
        $entry = $this->entityManager->find(AppStateEntry::class, $key);

        if (null === $entry) {
            $entry = new AppStateEntry($key, $value);
            $this->entityManager->persist($entry);
        } else {
            $entry->change($value);
        }

        $this->entityManager->flush();
    }
}
