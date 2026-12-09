<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Http\Security;

use Fotokoha\Domain\Admin\AdminUser;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * What Symfony Security knows about a logged-in admin. Keeps the security
 * interfaces out of the domain's AdminUser.
 */
final readonly class AdminIdentity implements UserInterface, PasswordAuthenticatedUserInterface
{
    /**
     * @param non-empty-string $email
     */
    private function __construct(
        public string $id,
        private string $email,
        private string $passwordHash,
    ) {
    }

    public static function of(AdminUser $admin): self
    {
        $email = $admin->email()->value;
        \assert('' !== $email);

        return new self($admin->id()->value, $email, $admin->passwordHash());
    }

    public function getRoles(): array
    {
        return ['ROLE_ADMIN'];
    }

    public function getUserIdentifier(): string
    {
        return $this->email;
    }

    public function getPassword(): string
    {
        return $this->passwordHash;
    }

    #[\Deprecated]
    public function eraseCredentials(): void
    {
    }
}
