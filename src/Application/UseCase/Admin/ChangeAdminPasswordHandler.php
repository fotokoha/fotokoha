<?php

declare(strict_types=1);

namespace Fotokoha\Application\UseCase\Admin;

use Fotokoha\Application\Exception\NotFound;
use Fotokoha\Application\Exception\WeakPassword;
use Fotokoha\Application\Port\AdminRepository;
use Fotokoha\Application\Port\PasswordHasher;
use Fotokoha\Domain\Admin\AdminUserId;

final readonly class ChangeAdminPasswordHandler
{
    public function __construct(
        private AdminRepository $admins,
        private PasswordHasher $hasher,
    ) {
    }

    public function __invoke(ChangeAdminPassword $command): void
    {
        $admin = $this->admins->ofId(AdminUserId::fromString($command->adminId)) ?? throw NotFound::admin();

        if (mb_strlen($command->plainPassword) < WeakPassword::MIN_LENGTH) {
            throw new WeakPassword();
        }

        $admin->changePasswordHash($this->hasher->hash($command->plainPassword));
        $this->admins->save($admin);
    }
}
