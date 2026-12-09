<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Double;

use Fotokoha\Application\Port\DailyDigest;
use Fotokoha\Application\Port\DigestMailer;
use Fotokoha\Domain\Admin\EmailAddress;

final class RecordingDigestMailer implements DigestMailer
{
    /**
     * @var list<array{recipient: string, digest: DailyDigest}>
     */
    private array $sent = [];

    public function send(EmailAddress $recipient, DailyDigest $digest): void
    {
        $this->sent[] = ['recipient' => $recipient->value, 'digest' => $digest];
    }

    /**
     * @return list<array{recipient: string, digest: DailyDigest}>
     */
    public function sent(): array
    {
        return $this->sent;
    }
}
