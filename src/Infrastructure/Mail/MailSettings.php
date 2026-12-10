<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Mail;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mime\Address;

/**
 * What the installation can do with mail, as far as the settings tell.
 */
final readonly class MailSettings
{
    public function __construct(
        #[Autowire('%env(MAILER_DSN)%')]
        #[\SensitiveParameter]
        private string $mailerDsn,
        private string $siteUrl,
        private string $mailFrom,
        private string $clubName,
    ) {
    }

    /**
     * @return 'none'|'native'|'smtp'|'other'
     */
    public function transport(): string
    {
        return match (strstr($this->mailerDsn, '://', true)) {
            'null' => 'none',
            'native', 'sendmail' => 'native',
            'smtp', 'smtps' => 'smtp',
            default => 'other',
        };
    }

    /**
     * Mails come from "[Fotokoha] Name of the club", so admins see at a
     * glance which installation is writing; without a name, from "Fotokoha".
     */
    public function sender(): Address
    {
        $clubName = trim($this->clubName);

        return new Address($this->mailFrom, '' === $clubName ? 'Fotokoha' : '[Fotokoha] '.$clubName);
    }

    /**
     * A mail with a link that grants something needs a transport and the
     * configured address of the site. Without APP_URL the link would have
     * to start with the host name of the current request, which whoever
     * sends that request chooses.
     */
    public function canSendSecretLinks(): bool
    {
        return 'none' !== $this->transport() && '' !== $this->siteUrl;
    }
}
