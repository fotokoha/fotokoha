<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Persistence\Repository;

use Doctrine\ORM\EntityManagerInterface;
use Fotokoha\Application\Port\AdminRepository;
use Fotokoha\Domain\Admin\AdminUser;
use Fotokoha\Domain\Admin\AdminUserId;
use Fotokoha\Domain\Admin\EmailAddress;

final readonly class DoctrineAdminRepository implements AdminRepository
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function save(AdminUser $admin): void
    {
        $this->entityManager->persist($admin);
        $this->entityManager->flush();
    }

    public function ofId(AdminUserId $id): ?AdminUser
    {
        return $this->entityManager->find(AdminUser::class, $id);
    }

    public function ofEmail(EmailAddress $email): ?AdminUser
    {
        return $this->entityManager->getRepository(AdminUser::class)->findOneBy(['email' => $email]);
    }

    public function ofResetTokenHash(string $hash): ?AdminUser
    {
        return $this->entityManager->getRepository(AdminUser::class)->findOneBy(['resetTokenHash' => $hash]);
    }

    public function remove(AdminUser $admin): void
    {
        $this->entityManager->remove($admin);
        $this->entityManager->flush();
    }

    public function all(): array
    {
        return $this->entityManager->getRepository(AdminUser::class)->findBy([], ['email' => 'ASC']);
    }
}
