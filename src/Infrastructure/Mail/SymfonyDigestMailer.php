<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Mail;

use Fotokoha\Application\Port\DailyDigest;
use Fotokoha\Application\Port\DigestMailer;
use Fotokoha\Application\Port\EventDigest;
use Fotokoha\Domain\Admin\EmailAddress;
use Fotokoha\Infrastructure\Install\UpdateCheck;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * Sends the digest as a plain-text mail. Whether it leaves through the
 * club's SMTP account or the webspace's own mail function is decided by
 * MAILER_DSN alone.
 */
final readonly class SymfonyDigestMailer implements DigestMailer
{
    public function __construct(
        private MailerInterface $mailer,
        private MailSettings $settings,
        private Environment $twig,
        private TranslatorInterface $translator,
        private UrlGeneratorInterface $urls,
        private LoggerInterface $logger,
        private LocaleSwitcher $localeSwitcher,
        private UpdateCheck $updateCheck,
        private string $clubLocale,
        private string $siteUrl,
    ) {
    }

    public function send(EmailAddress $recipient, DailyDigest $digest): void
    {
        $update = $this->updateCheck->availableVersion();
        $newFiles = array_sum(array_map(static fn (EventDigest $event): int => $event->newFiles, $digest->events));

        // The request that triggers the digest may be any visitor's. The
        // mail is written in the club's language, not in that visitor's.
        $email = $this->localeSwitcher->runWithLocale($this->clubLocale, fn (): Email => (new Email())
            ->from($this->settings->sender())
            ->to($recipient->value)
            ->subject($this->translator->trans('mail.digest.subject', ['%count%' => $newFiles]))
            ->text($this->twig->render('mail/digest.txt.twig', [
                'digest' => $digest,
                'locale' => $this->clubLocale,
                'adminUrl' => $this->adminUrl(),
                'updateVersion' => $update,
                'updateUrl' => null === $update ? null : UpdateCheck::releasePage($update),
            ])));
        $email->getHeaders()->addTextHeader('Auto-Submitted', 'auto-generated');
        $email->getHeaders()->addTextHeader('Content-Language', $this->clubLocale);

        try {
            $this->mailer->send($email);
        } catch (TransportExceptionInterface $error) {
            // One unreachable mailbox must not keep the other admins from
            // their digest, nor break the request that triggered it.
            $this->logger->error('The digest could not be sent: {message}', ['message' => $error->getMessage()]);
        }
    }

    /**
     * Starts with the configured address of the site. Taking the host from
     * the current request instead would let whoever sends the first
     * request after the digest hour, with a Host header of their choice,
     * put a link to their own server into the admins' mail.
     */
    private function adminUrl(): string
    {
        if ('' === $this->siteUrl) {
            return $this->urls->generate('admin_dashboard', [], UrlGeneratorInterface::ABSOLUTE_URL);
        }

        return rtrim($this->siteUrl, '/').$this->urls->generate('admin_dashboard');
    }
}
