<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Mail;

use Fotokoha\Application\Port\PasswordResetMailer;
use Fotokoha\Domain\Admin\EmailAddress;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * Sends the reset link as a plain-text mail in the club's language.
 */
final readonly class SymfonyPasswordResetMailer implements PasswordResetMailer
{
    public function __construct(
        private MailerInterface $mailer,
        private MailSettings $settings,
        private Environment $twig,
        private TranslatorInterface $translator,
        private UrlGeneratorInterface $urls,
        private LoggerInterface $logger,
        private LocaleSwitcher $localeSwitcher,
        private string $mailFrom,
        private string $clubLocale,
        private string $siteUrl,
        private string $timezone,
    ) {
    }

    public function send(EmailAddress $recipient, #[\SensitiveParameter] string $token, \DateTimeImmutable $expiresAt): void
    {
        if (!$this->settings->canSendSecretLinks()) {
            $this->logger->error('A password reset was requested, but no mail transport or no APP_URL is configured.');

            return;
        }

        $link = rtrim($this->siteUrl, '/').$this->urls->generate('admin_password_reset', ['token' => $token]);

        $email = $this->localeSwitcher->runWithLocale($this->clubLocale, fn (): Email => (new Email())
            ->from(new Address($this->mailFrom, 'Fotokoha'))
            ->to($recipient->value)
            ->subject($this->translator->trans('mail.reset.subject'))
            ->text($this->twig->render('mail/password_reset.txt.twig', [
                'link' => $link,
                'expiresAt' => $expiresAt->setTimezone(new \DateTimeZone($this->timezone)),
                'locale' => $this->clubLocale,
            ])));
        $email->getHeaders()->addTextHeader('Auto-Submitted', 'auto-generated');

        try {
            $this->mailer->send($email);
        } catch (TransportExceptionInterface $error) {
            $this->logger->error('The password reset mail could not be sent: {message}', ['message' => $error->getMessage()]);
        }
    }
}
