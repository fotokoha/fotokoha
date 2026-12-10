<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Functional\Admin;

final class LoginTest extends AdminWebTestCase
{
    public function testTheAdminAreaRequiresALogin(): void
    {
        $this->client->request('GET', '/admin');

        self::assertResponseRedirects('/admin/login');
    }

    public function testAnAdminLogsInAndReachesTheOverview(): void
    {
        $this->logIn();

        self::assertResponseRedirects('/admin');
        $this->client->followRedirect();
        self::assertSelectorTextContains('h1', 'Veranstaltungen');
    }

    public function testAWrongPasswordIsRejectedWithoutSayingWhatWasWrong(): void
    {
        $this->logIn(password: 'not the password');
        $this->client->followRedirect();
        $wrongPassword = $this->client->getCrawler()->filter('.notice--error')->text();

        $this->logIn(email: 'nobody@example.org');
        $this->client->followRedirect();

        self::assertResponseStatusCodeSame(401);
        self::assertSelectorTextSame('.notice--error', $wrongPassword);
        self::assertSelectorCount(1, 'h1');
    }

    public function testRepeatedFailuresAreThrottled(): void
    {
        for ($attempt = 1; $attempt <= 6; ++$attempt) {
            $this->logIn(password: 'not the password');
        }

        $this->client->followRedirect();
        self::assertSelectorTextContains('.notice--error', 'Zu viele');

        $this->logIn();
        $this->client->followRedirect();
        self::assertSelectorExists('.notice--error', 'Even the right password is refused while throttled.');
    }

    public function testLoggingOutEndsTheSession(): void
    {
        $this->logIn();
        $this->client->request('GET', '/admin');
        $this->client->submitForm('Abmelden');

        self::assertResponseRedirects();
        $this->client->request('GET', '/admin');
        self::assertResponseRedirects('/admin/login');
    }

    public function testLoggingOutNeedsTheCsrfToken(): void
    {
        $this->logIn();
        $this->client->request('POST', '/admin/logout');

        $this->client->request('GET', '/admin');
        self::assertResponseIsSuccessful();
    }

    public function testNoPageIsOfferedToSearchEngines(): void
    {
        $this->client->request('GET', '/admin/login');

        self::assertResponseHeaderSame('X-Robots-Tag', 'noindex, nofollow');
        self::assertSelectorExists('meta[name="robots"][content="noindex, nofollow"]');
    }

    public function testAnUnknownAddressIsARealNotFoundPageInTheSiteLayout(): void
    {
        self::ensureKernelShutdown();
        $client = static::createClient(['debug' => false], ['HTTP_ACCEPT_LANGUAGE' => 'de']);
        $client->request('GET', '/no-such-page');

        self::assertResponseStatusCodeSame(404);
        self::assertSelectorTextContains('h1', 'Hier gibt es kein Foto');
        self::assertSelectorExists('a.brand');
    }

    public function testTheStartPageLeadsToTheLogin(): void
    {
        $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(1, 'h1');
        self::assertSelectorExists('a[href="/admin/login"]');
    }
}
