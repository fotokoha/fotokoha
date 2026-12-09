<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Functional\Admin;

use Doctrine\DBAL\Connection;
use Fotokoha\Application\UseCase\Admin\RegisterAdmin;
use Fotokoha\Application\UseCase\Admin\RegisterAdminHandler;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Full requests against the real database. Every test starts with empty
 * tables, one admin account and no remembered login attempts.
 */
abstract class AdminWebTestCase extends WebTestCase
{
    protected const EMAIL = 'anna@example.org';
    protected const PASSWORD = 'correct horse battery';

    private const TABLES = ['uploaded_files', 'pending_uploads', 'uploader_sessions', 'events', 'admin_users', 'app_state'];

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();

        $connection = self::getContainer()->get(Connection::class);

        foreach (self::TABLES as $table) {
            $connection->executeStatement('DELETE FROM '.$table);
        }

        self::getContainer()->get('cache.rate_limiter')->clear();

        $this->registerAdmin(self::EMAIL, self::PASSWORD);
    }

    protected function registerAdmin(string $email, string $password): void
    {
        self::getContainer()->get(RegisterAdminHandler::class)(new RegisterAdmin($email, $password));
    }

    protected function logIn(string $email = self::EMAIL, string $password = self::PASSWORD): void
    {
        $this->client->request('GET', '/admin/login');
        $this->client->submitForm('Anmelden', ['email' => $email, 'password' => $password]);
    }

    /**
     * @param array<string, string> $overrides
     */
    protected function createEvent(array $overrides = []): void
    {
        $this->client->request('GET', '/admin/events/new');
        $this->client->submitForm('Anlegen', $overrides + [
            'event_create[title]' => 'Sommerfest',
            'event_create[date]' => '2026-07-04',
            'event_create[folder]' => '',
            'event_create[validUntil]' => self::inDays(10),
            'event_create[totalLimitGb]' => '20',
        ]);
    }

    /**
     * A moment relative to now, the way a datetime-local field submits it.
     */
    protected static function inDays(int $days): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Berlin')))
            ->modify(\sprintf('%+d days', $days))
            ->format('Y-m-d\TH:i');
    }
}
