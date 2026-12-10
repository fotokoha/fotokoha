<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Functional\Admin;

use Fotokoha\Infrastructure\Install\UpdateCheck;
use Fotokoha\Tests\Support\OverridesEnv;
use Fotokoha\Tests\Support\UpdateChecks;
use Symfony\Component\HttpClient\Response\MockResponse;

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

    public function testAWorkingCopyShowsNothingAboutUpdates(): void
    {
        $this->logIn();
        $this->client->request('GET', '/admin/system');

        self::assertSelectorNotExists('#update-notice');
    }

    public function testAWaitingUpdateIsAnnouncedWithALinkToTheRelease(): void
    {
        $check = UpdateChecks::forRelease('1.0.0', UpdateChecks::latestIs('v1.1.0'));
        $check->refresh();
        $this->useUpdateCheck($check);

        $this->logIn();
        $this->client->request('GET', '/admin/system');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#update-notice', 'Fotokoha 1.1.0 ist verfügbar.');
        self::assertSelectorExists('#update-notice a[href="https://github.com/fotokoha/fotokoha/releases/tag/v1.1.0"]');
        self::assertSelectorTextContains('main', 'fragt der Server etwa einmal täglich bei GitHub');
    }

    public function testTheLatestVersionSaysWhenItWasChecked(): void
    {
        $check = UpdateChecks::forRelease('1.1.0', UpdateChecks::latestIs('v1.1.0'));
        $check->refresh();
        $this->useUpdateCheck($check);

        $this->logIn();
        $this->client->request('GET', '/admin/system');

        self::assertSelectorTextContains('#update-notice', 'Es ist keine neuere Version bekannt (zuletzt geprüft: 06.12.2026, 09:00 Uhr).');
    }

    public function testAnUnreachableGitHubIsSaidSoWithoutAlarm(): void
    {
        $check = UpdateChecks::forRelease('1.1.0', new MockResponse('', ['http_code' => 500]));
        $check->refresh();
        $this->useUpdateCheck($check);

        $this->logIn();
        $this->client->request('GET', '/admin/system');

        self::assertSelectorTextContains('#update-notice', 'hat GitHub nicht erreicht');
        self::assertSelectorNotExists('.notice--error');
    }

    public function testASwitchedOffCheckIsNamedAsSuch(): void
    {
        $this->useUpdateCheck(UpdateChecks::forRelease('1.0.0', null, enabled: false));

        $this->logIn();
        $this->client->request('GET', '/admin/system');

        self::assertSelectorTextContains('#update-notice', 'ausgeschaltet');
        self::assertSelectorTextNotContains('main', 'einmal täglich bei GitHub');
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

    /**
     * Stands in for the release this working copy is not. The kernel must
     * then stay the same for all requests of the test.
     */
    private function useUpdateCheck(UpdateCheck $check): void
    {
        $this->client->disableReboot();
        self::getContainer()->set(UpdateCheck::class, $check);
    }
}
