<?php

declare(strict_types=1);

namespace Fotokoha\Application\UseCase\Admin;

use Fotokoha\Application\Port\AdminRepository;
use Fotokoha\Application\Port\Clock;
use Fotokoha\Application\Port\PasswordResetMailer;
use Fotokoha\Application\Port\TokenGenerator;
use Fotokoha\Domain\Admin\EmailAddress;
use Fotokoha\Domain\Shared\InvalidValue;

/**
 * Sends a reset link to an admin who forgot the password. An unknown or
 * malformed address is passed over in silence, so the answer does not
 * tell whether an account exists.
 */
final readonly class RequestPasswordResetHandler
{
    public function __construct(
        private AdminRepository $admins,
        private TokenGenerator $tokens,
        private PasswordResetMailer $mailer,
        private Clock $clock,
    ) {
    }

    public function __invoke(RequestPasswordReset $command): void
    {
        try {
            $admin = $this->admins->ofEmail(EmailAddress::fromString($command->email));
        } catch (InvalidValue) {
            return;
        }

        if (null === $admin) {
            return;
        }

        // As random as a session token: 256 bits, URL-safe.
        $token = $this->tokens->sessionToken();
        $admin->allowPasswordReset($token, $this->clock->now());
        $this->admins->save($admin);

        $this->mailer->send(
            $admin->email(),
            $token,
            $admin->resetExpiresAt() ?? throw new \LogicException('A reset that was just allowed has an end.'),
        );
    }
}
