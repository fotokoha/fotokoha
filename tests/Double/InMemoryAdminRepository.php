<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Double;

use Fotokoha\Application\Port\AdminRepository;
use Fotokoha\Domain\Admin\AdminUser;
use Fotokoha\Domain\Admin\AdminUserId;
use Fotokoha\Domain\Admin\EmailAddress;

final class InMemoryAdminRepository implements AdminRepository
{
    /**
     * @var array<string, AdminUser>
     */
    private array $admins = [];

    public function save(AdminUser $admin): void
    {
        $this->admins[$admin->id()->value] = $admin;
    }

    public function ofId(AdminUserId $id): ?AdminUser
    {
        return $this->admins[$id->value] ?? null;
    }

    public function ofEmail(EmailAddress $email): ?AdminUser
    {
        foreach ($this->admins as $admin) {
            if ($admin->email()->equals($email)) {
                return $admin;
            }
        }

        return null;
    }

    public function ofResetTokenHash(string $hash): ?AdminUser
    {
        foreach ($this->admins as $admin) {
            $property = new \ReflectionProperty($admin, 'resetTokenHash');

            if ($property->getValue($admin) === $hash) {
                return $admin;
            }
        }

        return null;
    }

    public function remove(AdminUser $admin): void
    {
        unset($this->admins[$admin->id()->value]);
    }

    public function all(): array
    {
        return array_values($this->admins);
    }
}
