<?php

declare(strict_types=1);

namespace Fotokoha\Application\Port;

use Fotokoha\Domain\Admin\AdminUser;
use Fotokoha\Domain\Admin\AdminUserId;
use Fotokoha\Domain\Admin\EmailAddress;

interface AdminRepository
{
    public function save(AdminUser $admin): void;

    public function ofId(AdminUserId $id): ?AdminUser;

    public function ofEmail(EmailAddress $email): ?AdminUser;

    /**
     * @param string $hash as returned by AdminUser::hashOfResetToken()
     */
    public function ofResetTokenHash(string $hash): ?AdminUser;

    public function remove(AdminUser $admin): void;

    /**
     * @return list<AdminUser>
     */
    public function all(): array;
}
