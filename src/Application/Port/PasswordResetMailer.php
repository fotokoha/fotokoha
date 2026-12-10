<?php

declare(strict_types=1);

namespace Fotokoha\Application\Port;

use Fotokoha\Domain\Admin\EmailAddress;

interface PasswordResetMailer
{
    /**
     * Sends the link that lets the recipient set a new password. Must not
     * throw when the mail cannot be sent: the caller answers the same way
     * whether or not an account exists.
     *
     * @param string $token the raw token; it exists only in this mail
     */
    public function send(EmailAddress $recipient, #[\SensitiveParameter] string $token, \DateTimeImmutable $expiresAt): void;
}
