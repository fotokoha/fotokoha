<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Mail;

use Fotokoha\Application\Port\DailyDigest;
use Fotokoha\Application\Port\DigestMailer;
use Fotokoha\Application\Port\EventDigest;
use Fotokoha\Domain\Admin\EmailAddress;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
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
        private Environment $twig,
        private TranslatorInterface $translator,
        private UrlGeneratorInterface $urls,
        private LoggerInterface $logger,
        private string $mailFrom,
    ) {
    }

    public function send(EmailAddress $recipient, DailyDigest $digest): void
    {
        $newFiles = array_sum(array_map(static fn (EventDigest $event): int => $event->newFiles, $digest->events));

        $email = (new Email())
            ->from(new Address($this->mailFrom, 'Fotokoha'))
            ->to($recipient->value)
            ->subject($this->translator->trans('mail.digest.subject', ['%count%' => $newFiles]))
            ->text($this->twig->render('mail/digest.txt.twig', [
                'digest' => $digest,
                'locale' => $this->translator->getLocale(),
                'adminUrl' => $this->urls->generate('admin_dashboard', [], UrlGeneratorInterface::ABSOLUTE_URL),
            ]));
        $email->getHeaders()->addTextHeader('Auto-Submitted', 'auto-generated');

        try {
            $this->mailer->send($email);
        } catch (TransportExceptionInterface $error) {
            // One unreachable mailbox must not keep the other admins from
            // their digest, nor break the request that triggered it.
            $this->logger->error('The digest could not be sent: {message}', ['message' => $error->getMessage()]);
        }
    }
}
