<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Functional\Admin;

use Fotokoha\Tests\Support\OverridesEnv;

final class SystemPageTest extends AdminWebTestCase
{
    use OverridesEnv;

    public function testThePageNeedsALogin(): void
    {
        $this->client->request('GET', '/admin/system');

        self::assertResponseRedirects('/admin/login');
    }

    public function testTheAdminFindsTheCronAddressAndWhatTheServerOffers(): void
    {
        $this->logIn();
        $this->client->request('GET', '/admin/system');

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(1, 'h1');
        self::assertSelectorExists('.site-nav a[href="/admin/system"][aria-current="page"]');
        self::assertInputValueSame('cron-url', 'http://localhost/cron/test-cron-token-0123456789abcdefghij');
        self::assertSelectorTextContains('#mail-heading + dl', 'Kein Versand');
        self::assertSelectorNotExists('form[action="/admin/system/test-mail"]');
        self::assertSelectorTextContains('.check-list', 'PHP-Erweiterung gd');
        self::assertSelectorTextContains('main', 'Entwicklungsstand');
    }

    public function testWithoutACronSecretThePageSaysHowToSetOneUp(): void
    {
        $this->restartWith('CRON_TOKEN', '');
        $this->client->request('GET', '/admin/system');

        self::assertSelectorNotExists('#cron-url');
        self::assertSelectorTextContains('main', 'Es ist keine Cron-Adresse eingerichtet');
    }

    public function testATestMailGoesToTheLoggedInAdmin(): void
    {
        // A mail command that swallows the message and sends nothing.
        $this->restartWith('MAILER_DSN', 'sendmail://default?command='.rawurlencode("/bin/sh -c 'cat >/dev/null' mail -t"));
        $this->client->request('GET', '/admin/system');
        self::assertSelectorTextContains('#mail-heading + dl', 'Mailfunktion des Webspace');

        $this->client->submitForm('Testmail an mich senden');

        self::assertResponseIsSuccessful();
        self::assertEmailCount(1);
        $mail = self::getMailerMessage();
        self::assertNotNull($mail);
        self::assertEmailAddressContains($mail, 'To', self::EMAIL);
        self::assertSelectorTextContains('.notice--success', 'Die Testmail an '.self::EMAIL.' ist abgeschickt');
    }

    public function testAFailingMailServerIsReportedWithItsAnswer(): void
    {
        $this->restartWith('MAILER_DSN', 'smtp://127.0.0.1:1');
        $this->client->request('GET', '/admin/system');
        self::assertSelectorTextContains('#mail-heading + dl', 'SMTP-Postfach');

        $this->client->submitForm('Testmail an mich senden');

        self::assertResponseStatusCodeSame(502);
        self::assertSelectorTextContains('.notice--error', 'Die Testmail ließ sich nicht senden');
        self::assertSelectorTextContains('.notice--error', '127.0.0.1');
    }

    public function testTheTestMailNeedsTheCsrfToken(): void
    {
        $this->logIn();
        $this->client->request('POST', '/admin/system/test-mail');

        self::assertResponseStatusCodeSame(403);
    }

    private function restartWith(string $variable, string $value): void
    {
        $this->setEnv($variable, $value);
        self::ensureKernelShutdown();
        $this->client = static::createClient(server: ['HTTP_ACCEPT_LANGUAGE' => 'de']);
        $this->logIn();
    }
}
