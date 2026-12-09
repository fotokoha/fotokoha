<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Functional\Admin;

final class AccountAdministrationTest extends AdminWebTestCase
{
    private const OTHER = 'bernd@example.org';

    protected function setUp(): void
    {
        parent::setUp();
        $this->logIn();
    }

    public function testAnAdminCreatesAnotherAccountThatCanLogIn(): void
    {
        $this->createAccount(self::OTHER, 'another long password');

        self::assertResponseRedirects('/admin/accounts');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.account-list', self::OTHER);

        $this->client->submitForm('Abmelden');
        $this->logIn(self::OTHER, 'another long password');
        self::assertResponseRedirects('/admin');
    }

    public function testAnAddressCanOnlyHaveOneAccount(): void
    {
        $this->createAccount(self::EMAIL, 'another long password');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.form-errors', 'gibt es schon ein Konto');
    }

    public function testAShortPasswordIsRefused(): void
    {
        $this->createAccount(self::OTHER, 'too short');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('#admin_create_password[aria-invalid="true"]');
    }

    public function testTheOnlyAccountOffersNoRemoval(): void
    {
        $this->client->request('GET', '/admin/accounts');

        self::assertSelectorTextContains('.account-list', 'Das bist du');
        self::assertSelectorNotExists('form[action$="/remove"]');
    }

    public function testTheDigestCanBeSwitchedOffAndOn(): void
    {
        $this->client->request('GET', '/admin/accounts');
        $this->client->submitForm('Zusammenfassung ausschalten');
        $this->client->followRedirect();

        self::assertSelectorTextContains('.account-list', 'keine tägliche Zusammenfassung');

        $this->client->submitForm('Zusammenfassung einschalten');
        $this->client->followRedirect();

        self::assertSelectorTextContains('.account-list', 'erhält die tägliche Zusammenfassung');
    }

    public function testARemovedAccountIsLoggedOutAtOnce(): void
    {
        $this->registerAdmin(self::OTHER, 'another long password');
        $this->client->request('GET', '/admin/accounts');

        $own = $this->client->getCrawler()->filter('.account-list li')->reduce(
            static fn ($item): bool => str_contains($item->text(), 'Das bist du'),
        );
        $this->client->submit($own->filter('form[action$="/remove"]')->form());

        $this->client->request('GET', '/admin');
        self::assertResponseRedirects('/admin/login');
    }

    public function testRemovingNeedsTheCsrfToken(): void
    {
        $this->registerAdmin(self::OTHER, 'another long password');
        $this->client->request('GET', '/admin/accounts');
        $action = $this->client->getCrawler()->filter('form[action$="/remove"]')->attr('action');
        self::assertIsString($action);

        $this->client->request('POST', $action, ['_token' => 'forged']);

        self::assertResponseStatusCodeSame(403);
    }

    public function testChangingThePasswordNeedsTheCurrentOneAndEndsTheSession(): void
    {
        $this->client->request('GET', '/admin/accounts/password');
        $this->client->submitForm('Speichern', [
            'password_change[currentPassword]' => 'not the password',
            'password_change[newPassword][first]' => 'a brand new password',
            'password_change[newPassword][second]' => 'a brand new password',
        ]);
        self::assertResponseStatusCodeSame(422);

        $this->client->submitForm('Speichern', [
            'password_change[currentPassword]' => self::PASSWORD,
            'password_change[newPassword][first]' => 'a brand new password',
            'password_change[newPassword][second]' => 'a brand new password',
        ]);
        self::assertResponseRedirects('/admin/login');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.notice--success', 'Bitte melde dich neu an');

        $this->logIn(password: self::PASSWORD);
        $this->client->followRedirect();
        self::assertSelectorExists('.notice--error');

        $this->logIn(password: 'a brand new password');
        self::assertResponseRedirects('/admin');
    }

    private function createAccount(string $email, string $password): void
    {
        $this->client->request('GET', '/admin/accounts/new');
        $this->client->submitForm('Anlegen', [
            'admin_create[email]' => $email,
            'admin_create[password]' => $password,
        ]);
    }
}
