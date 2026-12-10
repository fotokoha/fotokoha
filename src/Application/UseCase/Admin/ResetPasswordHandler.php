<?php

declare(strict_types=1);

namespace Fotokoha\Application\UseCase\Admin;

use Fotokoha\Application\Exception\NotFound;
use Fotokoha\Application\Exception\WeakPassword;
use Fotokoha\Application\Port\AdminRepository;
use Fotokoha\Application\Port\Clock;
use Fotokoha\Application\Port\PasswordHasher;
use Fotokoha\Domain\Admin\AdminUser;
use Fotokoha\Domain\Shared\InvalidValue;

/**
 * Sets a new password for whoever holds an unexpired reset token. The
 * token works once.
 */
final readonly class ResetPasswordHandler
{
    public function __construct(
        private AdminRepository $admins,
        private PasswordHasher $hasher,
        private Clock $clock,
    ) {
    }

    public function __invoke(ResetPassword $command): void
    {
        $admin = $this->holderOf($command->token) ?? throw NotFound::admin();

        if (mb_strlen($command->plainPassword) < WeakPassword::MIN_LENGTH) {
            throw new WeakPassword();
        }

        $admin->changePasswordHash($this->hasher->hash($command->plainPassword));
        $this->admins->save($admin);
    }

    /**
     * Whether the link from the mail still works, asked before showing the form.
     */
    public function accepts(#[\SensitiveParameter] string $token): bool
    {
        return null !== $this->holderOf($token);
    }

    private function holderOf(#[\SensitiveParameter] string $token): ?AdminUser
    {
        try {
            $admin = $this->admins->ofResetTokenHash(AdminUser::hashOfResetToken($token));
        } catch (InvalidValue) {
            return null;
        }

        return null !== $admin && $admin->acceptsResetToken($token, $this->clock->now()) ? $admin : null;
    }
}
