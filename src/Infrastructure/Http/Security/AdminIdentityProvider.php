<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Http\Security;

use Fotokoha\Application\Port\AdminRepository;
use Fotokoha\Domain\Admin\AdminUserId;
use Fotokoha\Domain\Admin\EmailAddress;
use Fotokoha\Domain\Shared\InvalidValue;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/**
 * @implements UserProviderInterface<AdminIdentity>
 */
final readonly class AdminIdentityProvider implements UserProviderInterface
{
    public function __construct(private AdminRepository $admins)
    {
    }

    public function loadUserByIdentifier(string $identifier): UserInterface
    {
        try {
            $admin = $this->admins->ofEmail(EmailAddress::fromString($identifier));
        } catch (InvalidValue) {
            $admin = null;
        }

        return AdminIdentity::of($admin ?? throw new UserNotFoundException());
    }

    /**
     * Runs on every request of a logged-in admin. A removed account ends
     * the session; a changed password does too, because Symfony compares
     * the stored hash.
     */
    public function refreshUser(UserInterface $user): UserInterface
    {
        if (!$user instanceof AdminIdentity) {
            throw new UnsupportedUserException();
        }

        $admin = $this->admins->ofId(AdminUserId::fromString($user->id));

        return AdminIdentity::of($admin ?? throw new UserNotFoundException());
    }

    public function supportsClass(string $class): bool
    {
        return AdminIdentity::class === $class;
    }
}
