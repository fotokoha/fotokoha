<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * A new version has been uploaded and its migrations have not run yet.
 * An empty database stands in for an outdated one.
 */
final class UpdateTest extends WebTestCase
{
    use DropsSchema;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient(server: ['HTTP_ACCEPT_LANGUAGE' => 'de']);
    }

    protected function tearDown(): void
    {
        self::restoreSchema();

        parent::tearDown();
    }

    public function testWithACurrentDatabaseThereIsNothingToDo(): void
    {
        $this->client->request('GET', '/admin/update');

        self::assertResponseRedirects('/admin');
    }

    public function testPendingMigrationsCloseTheSiteUntilTheButtonIsPressed(): void
    {
        self::dropAllTables();
        unlink(self::schemaMarker());

        $this->client->request('GET', '/');
        self::assertResponseStatusCodeSame(503);
        self::assertResponseHeaderSame('Retry-After', '300');

        $this->client->request('GET', '/u/'.str_repeat('x', 22));
        self::assertResponseStatusCodeSame(503);

        $this->client->request('GET', '/admin/login');
        self::assertResponseRedirects('/admin/update');

        $this->client->request('POST', '/admin/update');
        self::assertResponseStatusCodeSame(403);
        self::assertNotContains('events', self::tableNames());

        $this->client->request('GET', '/admin/update');
        self::assertResponseIsSuccessful();
        self::assertSelectorCount(1, 'h1');
        $this->client->submitForm('Datenbank jetzt aktualisieren');

        self::assertResponseRedirects('/admin');
        self::assertContains('events', self::tableNames());
        self::assertFileExists(self::schemaMarker());

        $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/admin/login');
        self::assertResponseIsSuccessful();
    }
}
