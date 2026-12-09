<?php

declare(strict_types=1);

namespace Fotokoha\Application\Port;

use Fotokoha\Domain\Admin\EmailAddress;

interface DigestMailer
{
    public function send(EmailAddress $recipient, DailyDigest $digest): void;
}
