<?php

declare(strict_types=1);

namespace Fotokoha\Application\UseCase\Admin;

use Fotokoha\Application\Exception\Conflict;
use Fotokoha\Application\Exception\NotFound;
use Fotokoha\Application\Port\AdminRepository;
use Fotokoha\Domain\Admin\AdminUserId;

final readonly class RemoveAdminHandler
{
    public function __construct(private AdminRepository $admins)
    {
    }

    public function __invoke(RemoveAdmin $command): void
    {
        $admin = $this->admins->ofId(AdminUserId::fromString($command->adminId)) ?? throw NotFound::admin();

        if (\count($this->admins->all()) < 2) {
            throw Conflict::lastAdmin();
        }

        $this->admins->remove($admin);
    }
}
