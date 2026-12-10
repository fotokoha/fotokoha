<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Functional\Admin;

use Fotokoha\Tests\Support\OverridesEnv;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

final class PasswordResetTest extends AdminWebTestCase
{
    use ClockSensitiveTrait;
    use OverridesEnv;

    private const NEW_PASSWORD = 'a brand new password';

    protected function setUp(): void
    {
        // A mail command that swallows the message and sends nothing.
        $this->setEnv('MAILER_DSN', 'sendmail://default?command='.rawurlencode("/bin/sh -c 'cat >/dev/null' mail -t"));
        $this->setEnv('APP_URL', 'https://fotos.verein.example');

        parent::setUp();
    }

    public function testTheLoginPageLeadsToTheResetAndTheMailToANewPassword(): void
    {
        $this->client->request('GET', '/admin/login');
        $this->client->clickLink('Passwort vergessen?');
        self::assertSelectorTextContains('h1', 'Passwort vergessen');

        $this->client->submitForm('Link senden', ['password_forgot[email]' => self::EMAIL]);

        self::assertEmailCount(1);
        $mail = self::getMailerMessage();
        self::assertNotNull($mail);
        self::assertEmailAddressContains($mail, 'To', self::EMAIL);
        self::assertEmailHeaderSame($mail, 'Subject', 'Fotokoha – neues Passwort festlegen');
        $link = $this->linkIn($mail);

        $this->client->followRedirect();
        self::assertSelectorTextContains('.notice', 'Wenn es zu dieser Adresse ein Konto gibt');

        $this->client->request('GET', $link);
        self::assertSelectorTextContains('h1', 'Neues Passwort festlegen');
        $this->client->submitForm('Speichern', [
            'password_reset[newPassword][first]' => self::NEW_PASSWORD,
            'password_reset[newPassword][second]' => self::NEW_PASSWORD,
        ]);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.notice', 'Das neue Passwort ist gespeichert');

        $this->logIn(password: self::NEW_PASSWORD);
        $this->client->followRedirect();
        self::assertSelectorTextContains('h1', 'Veranstaltungen');

        // The link from the mail works once.
        $this->client->request('GET', $link);
        self::assertResponseStatusCodeSame(404);
        self::assertSelectorTextContains('h1', 'Dieser Link gilt nicht mehr');
    }

    public function testTheLinkStartsWithTheConfiguredAddressWhateverHostTheRequestNames(): void
    {
        $this->client->request('GET', '/admin/password/forgot', server: ['HTTP_HOST' => 'evil.example']);
        $this->client->submitForm('Link senden', ['password_forgot[email]' => self::EMAIL], serverParameters: ['HTTP_HOST' => 'evil.example']);

        $mail = self::getMailerMessage();
        self::assertNotNull($mail);
        $this->linkIn($mail);
        self::assertStringNotContainsString('evil.example', $mail->toString());
    }

    public function testAnUnknownAddressGetsTheSameAnswerButNoMail(): void
    {
        $this->client->request('GET', '/admin/password/forgot');
        $this->client->submitForm('Link senden', ['password_forgot[email]' => 'fremd@example.org']);

        self::assertEmailCount(0);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.notice', 'Wenn es zu dieser Adresse ein Konto gibt');
    }

    public function testTheOldPasswordKeepsWorkingUntilANewOneIsSet(): void
    {
        $this->requestLink();

        $this->logIn();
        $this->client->followRedirect();

        self::assertSelectorTextContains('h1', 'Veranstaltungen');
    }

    public function testTheLinkExpiresAfterAnHour(): void
    {
        $link = $this->requestLink();

        self::mockTime('+61 minutes');
        $this->client->request('GET', $link);

        self::assertResponseStatusCodeSame(404);
        self::assertSelectorTextContains('h1', 'Dieser Link gilt nicht mehr');
    }

    public function testAnInventedLinkIsRefused(): void
    {
        $this->client->request('GET', '/admin/password/reset/'.str_repeat('x', 43));

        self::assertResponseStatusCodeSame(404);
        self::assertSelectorTextContains('h1', 'Dieser Link gilt nicht mehr');
    }

    public function testAShortOrMistypedPasswordIsRefusedAndTheLinkStaysUsable(): void
    {
        $link = $this->requestLink();

        $this->client->request('GET', $link);
        $this->client->submitForm('Speichern', [
            'password_reset[newPassword][first]' => self::NEW_PASSWORD,
            'password_reset[newPassword][second]' => 'something else entirely',
        ]);
        self::assertResponseStatusCodeSame(422);

        $this->client->submitForm('Speichern', [
            'password_reset[newPassword][first]' => 'short',
            'password_reset[newPassword][second]' => 'short',
        ]);
        self::assertResponseStatusCodeSame(422);

        $this->client->request('GET', $link);
        self::assertResponseIsSuccessful();
    }

    public function testOneMailboxGetsThreeMailsAnHourAtMost(): void
    {
        for ($i = 0; $i < 3; ++$i) {
            $this->requestLink();
        }

        $this->client->request('GET', '/admin/password/forgot');
        $this->client->submitForm('Link senden', ['password_forgot[email]' => self::EMAIL]);

        self::assertEmailCount(0);
        self::assertResponseRedirects('/admin/login');
    }

    public function testOneSenderMayAskFiveTimesAnHour(): void
    {
        for ($i = 0; $i < 5; ++$i) {
            $this->client->request('GET', '/admin/password/forgot');
            $this->client->submitForm('Link senden', ['password_forgot[email]' => \sprintf('nobody%d@example.org', $i)]);
            self::assertResponseRedirects('/admin/login');
        }

        $this->client->request('GET', '/admin/password/forgot');
        $this->client->submitForm('Link senden', ['password_forgot[email]' => 'nobody5@example.org']);

        self::assertResponseStatusCodeSame(429);
    }

    public function testWithoutMailTheFeatureSaysSoInsteadOfPromisingAMail(): void
    {
        $this->setEnv('MAILER_DSN', 'null://null');
        self::ensureKernelShutdown();
        $this->client = static::createClient(server: ['HTTP_ACCEPT_LANGUAGE' => 'de']);

        $this->client->request('GET', '/admin/password/forgot');

        self::assertSelectorTextContains('.notice--error', 'versendet keine E-Mails');
        self::assertSelectorNotExists('form');
    }

    private function requestLink(): string
    {
        $this->client->request('GET', '/admin/password/forgot');
        $this->client->submitForm('Link senden', ['password_forgot[email]' => self::EMAIL]);
        $mail = self::getMailerMessage();
        self::assertNotNull($mail);

        return $this->linkIn($mail);
    }

    /**
     * @return string the path of the reset link
     */
    private function linkIn(RawMessage $mail): string
    {
        self::assertInstanceOf(Email::class, $mail);
        $text = (string) $mail->getTextBody();
        self::assertSame(1, preg_match('~https://fotos\.verein\.example(/admin/password/reset/[A-Za-z0-9_-]{43})\s~', $text, $match), $text);

        return $match[1];
    }
}
