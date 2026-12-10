<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Double;

use Fotokoha\Application\Port\PasswordResetMailer;
use Fotokoha\Domain\Admin\EmailAddress;

final class RecordingPasswordResetMailer implements PasswordResetMailer
{
    /**
     * @var list<array{recipient: string, token: string, expiresAt: \DateTimeImmutable}>
     */
    private array $sent = [];

    public function send(EmailAddress $recipient, #[\SensitiveParameter] string $token, \DateTimeImmutable $expiresAt): void
    {
        $this->sent[] = ['recipient' => $recipient->value, 'token' => $token, 'expiresAt' => $expiresAt];
    }

    /**
     * @return list<array{recipient: string, token: string, expiresAt: \DateTimeImmutable}>
     */
    public function sent(): array
    {
        return $this->sent;
    }
}
