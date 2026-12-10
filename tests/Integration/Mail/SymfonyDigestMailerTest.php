<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Integration\Mail;

use Fotokoha\Application\Port\DailyDigest;
use Fotokoha\Application\Port\DigestMailer;
use Fotokoha\Application\Port\EventDigest;
use Fotokoha\Domain\Admin\EmailAddress;
use Fotokoha\Domain\Shared\ByteSize;
use Fotokoha\Infrastructure\Install\UpdateCheck;
use Fotokoha\Infrastructure\Mail\MailSettings;
use Fotokoha\Infrastructure\Mail\SymfonyDigestMailer;
use Fotokoha\Tests\Support\OverridesEnv;
use Fotokoha\Tests\Support\UpdateChecks;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

final class SymfonyDigestMailerTest extends KernelTestCase
{
    use OverridesEnv;

    public function testTheMailIsInTheClubsLanguageWhoeverTriggersIt(): void
    {
        self::bootKernel();
        // An English visitor's request happens to be the first after 22:00.
        self::getContainer()->get(LocaleSwitcher::class)->setLocale('en');

        self::getContainer()->get(DigestMailer::class)->send(EmailAddress::fromString('vorstand@verein.example'), self::digest());

        $mail = self::getMailerMessage();
        self::assertNotNull($mail);
        self::assertEmailHeaderSame($mail, 'Subject', 'Fotokoha – 14 neue Dateien');
        self::assertEmailTextBodyContains($mail, 'Belegter Speicher');
        self::assertSame('en', self::getContainer()->get(LocaleSwitcher::class)->getLocale(), 'The visitor keeps their language.');
    }

    public function testAnEnglishClubGetsAnEnglishMailWithLinksToItsOwnAddress(): void
    {
        $this->setEnv('APP_LOCALE', 'en');
        // Whatever host the triggering request names, the link does not follow it.
        $this->setEnv('APP_URL', 'https://photos.club.example/');
        self::bootKernel();

        self::getContainer()->get(DigestMailer::class)->send(EmailAddress::fromString('board@club.example'), self::digest());

        $mail = self::getMailerMessage();
        self::assertNotNull($mail);
        self::assertEmailHeaderSame($mail, 'Subject', 'Fotokoha – 14 new files');
        // Without the "PM": the space before it differs between ICU versions.
        self::assertEmailTextBodyContains($mail, 'between Dec 5, 2026, 10:00');
        self::assertEmailTextBodyContains($mail, 'new photos and videos have arrived.');
        self::assertEmailTextBodyContains($mail, '- Link valid until Dec 23, 2026, 11:59');
        self::assertEmailTextBodyContains($mail, '(17 days left)');
        self::assertEmailTextBodyContains($mail, "To the administration:\nhttps://photos.club.example/admin\n");
    }

    public function testTheDigestIsAPlainTextMailInTheClubsTimeZone(): void
    {
        self::bootKernel();

        self::getContainer()->get(DigestMailer::class)->send(EmailAddress::fromString('vorstand@verein.example'), self::digest());

        self::assertEmailCount(1);
        $mail = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $mail);
        self::assertEmailAddressContains($mail, 'To', 'vorstand@verein.example');
        self::assertEmailAddressContains($mail, 'From', 'fotokoha@localhost');
        self::assertEmailHeaderSame($mail, 'Subject', 'Fotokoha – 14 neue Dateien');
        self::assertEmailHeaderSame($mail, 'Auto-Submitted', 'auto-generated');
        self::assertNull($mail->getHtmlBody());

        $nbsp = "\u{00A0}";
        self::assertSame(<<<TEXT
            Hallo,

            zwischen 05.12.2026, 22:00 Uhr und 06.12.2026, 22:00 Uhr sind neue Fotos und Videos angekommen.

            Sommerfest <b>2026</b>
            - Neue Uploader: 3
            - Neue Dateien: 12 (1,5{$nbsp}GB)
            - Belegter Speicher: 4{$nbsp}GB
            - Link gültig bis 23.12.2026, 23:59 Uhr (noch 17 Tage)

            Weihnachtsfeier
            - Neue Uploader: 0
            - Neue Dateien: 2 (3{$nbsp}MB)
            - Belegter Speicher: 3{$nbsp}MB
            - Der Link nimmt keine Uploads mehr an.

            Zur Verwaltung:
            http://localhost/admin

            --
            Diese Zusammenfassung kommt abends an Tagen mit neuen Uploads. In der Verwaltung lässt sie sich unter „Konten“ ausschalten.

            TEXT, $mail->getTextBody());
    }

    public function testTheDigestMentionsAWaitingUpdate(): void
    {
        self::bootKernel();
        $check = UpdateChecks::forRelease('1.0.0', UpdateChecks::latestIs('v1.2.0'));
        $check->refresh();
        self::getContainer()->set(UpdateCheck::class, $check);

        self::getContainer()->get(DigestMailer::class)->send(EmailAddress::fromString('vorstand@verein.example'), self::digest());

        $mail = self::getMailerMessage();
        self::assertNotNull($mail);
        self::assertEmailTextBodyContains($mail, "http://localhost/admin\n\nFotokoha 1.2.0 ist verfügbar. Neuerungen und Download:\nhttps://github.com/fotokoha/fotokoha/releases/tag/v1.2.0\n\n--");
    }

    public function testTheLastDayOfALinkIsNotCalledZeroDays(): void
    {
        self::bootKernel();

        self::getContainer()->get(DigestMailer::class)->send(EmailAddress::fromString('vorstand@verein.example'), new DailyDigest(
            self::at('2026-12-05 22:00'),
            self::at('2026-12-06 22:00'),
            [
                new EventDigest('Heute', 1, 1, ByteSize::fromBytes(10), ByteSize::fromBytes(10), self::at('2026-12-07 12:00'), true),
                new EventDigest('Morgen', 1, 1, ByteSize::fromBytes(10), ByteSize::fromBytes(10), self::at('2026-12-07 23:00'), true),
            ],
        ));

        $mail = self::getMailerMessage();
        self::assertNotNull($mail);
        self::assertEmailHeaderSame($mail, 'Subject', 'Fotokoha – 2 neue Dateien');
        self::assertEmailTextBodyContains($mail, '12:00 Uhr (noch weniger als ein Tag)');
        self::assertEmailTextBodyContains($mail, '23:00 Uhr (noch ein Tag)');
    }

    public function testTheSenderCarriesTheClubsNameAndTheMailItsLanguage(): void
    {
        $this->setEnv('APP_CLUB_NAME', 'Windsurfclub Musterstadt e. V.');
        self::bootKernel();

        self::getContainer()->get(DigestMailer::class)->send(EmailAddress::fromString('vorstand@verein.example'), self::digest());

        $mail = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $mail);
        self::assertSame('[Fotokoha] Windsurfclub Musterstadt e. V.', $mail->getFrom()[0]->getName());
        self::assertSame('fotokoha@localhost', $mail->getFrom()[0]->getAddress());
        self::assertEmailHeaderSame($mail, 'Content-Language', 'de');
    }

    public function testWithoutAClubNameTheSenderIsFotokoha(): void
    {
        self::bootKernel();

        self::getContainer()->get(DigestMailer::class)->send(EmailAddress::fromString('vorstand@verein.example'), self::digest());

        $mail = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $mail);
        self::assertSame('Fotokoha', $mail->getFrom()[0]->getName());
    }

    public function testAnUnreachableMailServerDoesNotBreakTheRun(): void
    {
        self::bootKernel();
        $container = self::getContainer();

        $failing = new class implements MailerInterface {
            public function send(\Symfony\Component\Mime\RawMessage $message, ?\Symfony\Component\Mailer\Envelope $envelope = null): void
            {
                throw new TransportException('Connection refused.');
            }
        };

        $mailer = new SymfonyDigestMailer(
            $failing,
            new MailSettings('smtp://localhost', '', 'fotokoha@localhost', ''),
            $container->get(Environment::class),
            $container->get(TranslatorInterface::class),
            $container->get(UrlGeneratorInterface::class),
            new NullLogger(),
            $container->get(LocaleSwitcher::class),
            UpdateChecks::forRelease('1.0.0', null),
            'de',
            '',
        );

        $mailer->send(EmailAddress::fromString('vorstand@verein.example'), self::digest());

        $this->addToAssertionCount(1);
    }

    private static function digest(): DailyDigest
    {
        return new DailyDigest(
            self::at('2026-12-05 22:00'),
            self::at('2026-12-06 22:00'),
            [
                new EventDigest(
                    'Sommerfest <b>2026</b>',
                    3,
                    12,
                    ByteSize::fromBytes(1610612736),
                    ByteSize::fromBytes(4 * 1024 ** 3),
                    self::at('2026-12-23 23:59'),
                    true,
                ),
                new EventDigest('Weihnachtsfeier', 0, 2, ByteSize::fromBytes(3 * 1024 ** 2), ByteSize::fromBytes(3 * 1024 ** 2), self::at('2026-12-01 12:00'), false),
            ],
        );
    }

    private static function at(string $time): \DateTimeImmutable
    {
        // Stored moments come back in UTC; the mail must show the club's zone.
        return (new \DateTimeImmutable($time, new \DateTimeZone('Europe/Berlin')))->setTimezone(new \DateTimeZone('UTC'));
    }
}
