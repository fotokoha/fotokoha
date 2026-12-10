<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Functional;

use Fotokoha\Tests\Support\OverridesEnv;
use Fotokoha\Tests\Support\TemporaryFolder;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Dotenv\Dotenv;

/**
 * The web installer against the test database. The settings file is
 * .tmp/test/env.local here instead of .env.local.
 */
final class InstallerTest extends WebTestCase
{
    use DropsSchema;
    use OverridesEnv;
    use ResetsState;

    private KernelBrowser $client;
    private string $envFile;
    private string $storageDir;
    private string $codeFile;

    protected function setUp(): void
    {
        $this->storageDir = TemporaryFolder::fresh('install').'/files';
        $this->envFile = \dirname(__DIR__, 2).'/.tmp/test/env.local';
        $this->codeFile = \dirname(__DIR__, 2).'/.tmp/test/install-code.txt';
        @unlink($this->envFile);
        @unlink($this->codeFile);

        $this->setEnv('APP_INSTALLED', '0');
        $this->client = static::createClient(server: ['HTTP_ACCEPT_LANGUAGE' => 'de']);
        self::getContainer()->get('cache.rate_limiter')->clear();
    }

    protected function tearDown(): void
    {
        @unlink($this->envFile);
        @unlink($this->codeFile);
        self::restoreSchema();

        parent::tearDown();
    }

    public function testBeforeTheInstallationEveryAddressLeadsToTheInstaller(): void
    {
        foreach (['/', '/admin', '/admin/login', '/u/'.str_repeat('x', 22), '/cron/'.str_repeat('x', 40)] as $address) {
            $this->client->request('GET', $address);
            self::assertResponseRedirects('/install', message: $address);
        }

        $this->unlock();
        self::assertResponseIsSuccessful();
        self::assertSelectorCount(1, 'h1');
        self::assertSelectorTextContains('h1', 'Fotokoha installieren');
        self::assertSelectorTextContains('.check-list', 'PHP ab Version 8.2');
        self::assertSelectorTextContains('.check-list', 'PHP-Erweiterung pdo_mysql');
        self::assertSelectorNotExists('.badge--missing');
        self::assertSelectorExists('a[href="/install/settings"]');
    }

    public function testWithoutTheCodeFromTheFileTheInstallerShowsNothing(): void
    {
        $this->client->request('GET', '/install');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Fotokoha ist noch nicht eingerichtet');
        self::assertSelectorTextContains('#install-code-help', '.tmp/test/install-code.txt');
        self::assertSelectorNotExists('.check-list', 'What the server offers is nobody else\'s business.');
        self::assertMatchesRegularExpression('/^([A-Z2-9]{4}-){4}[A-Z2-9]{4}\n\z/', (string) file_get_contents($this->codeFile));
        self::assertStringNotContainsString(trim((string) file_get_contents($this->codeFile)), (string) $this->client->getResponse()->getContent());

        foreach (['/install/settings', '/install/account'] as $step) {
            $this->client->request('GET', $step);
            self::assertResponseRedirects('/install', message: $step);
        }
    }

    public function testAWrongCodeIsRefusedAndTheRightOneMayBeTypedLoosely(): void
    {
        $this->client->request('GET', '/install');
        $code = trim((string) file_get_contents($this->codeFile));

        $this->client->submitForm('Weiter', ['code' => 'AAAA-AAAA-AAAA-AAAA-AAAA']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#install-code-errors', 'Der Code stimmt nicht');
        self::assertSame($code, trim((string) file_get_contents($this->codeFile)), 'The code stays the same.');

        $this->client->submitForm('Weiter', ['code' => ' '.strtolower(str_replace('-', ' ', $code)).' ']);
        self::assertResponseRedirects('/install');
        $this->client->followRedirect();
        self::assertSelectorTextContains('h1', 'Fotokoha installieren');
    }

    public function testTheCodeCannotBeGuessedWithoutEnd(): void
    {
        $this->client->request('GET', '/install');
        $token = $this->client->getCrawler()->filter('input[name="_token"]')->attr('value');

        for ($attempt = 0; $attempt < 10; ++$attempt) {
            $this->client->request('POST', '/install', ['code' => 'AAAA-AAAA-AAAA-AAAA-AAAA', '_token' => $token]);
            self::assertResponseStatusCodeSame(422);
        }

        $this->client->request('POST', '/install', ['code' => 'AAAA-AAAA-AAAA-AAAA-AAAA', '_token' => $token]);
        self::assertResponseStatusCodeSame(429);
    }

    public function testUnlockingNeedsTheCsrfToken(): void
    {
        $this->client->request('GET', '/install');

        $this->client->request('POST', '/install', ['code' => trim((string) file_get_contents($this->codeFile))]);

        self::assertResponseStatusCodeSame(403);
    }

    public function testTheAccountStepComesAfterTheSettings(): void
    {
        $this->unlock();
        $this->client->request('GET', '/install/account');

        self::assertResponseRedirects('/install/settings');
    }

    public function testWrongSettingsAreExplainedAndNothingIsWritten(): void
    {
        $this->unlock();
        $this->client->request('GET', '/install/settings');
        $this->client->submitForm('Speichern und weiter', $this->settings(['install_settings[dbPassword]' => 'wrong']));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.form-errors', 'Die Verbindung zur Datenbank hat nicht geklappt');

        $this->client->submitForm('Speichern und weiter', $this->settings([
            'install_settings[storageDir]' => \dirname(__DIR__, 2).'/public/uploads',
        ]));
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.field__errors', 'nicht im öffentlich erreichbaren Ordner');
        self::assertDirectoryDoesNotExist(\dirname(__DIR__, 2).'/public/uploads');

        $this->client->submitForm('Speichern und weiter', $this->settings(['install_settings[storageDir]' => 'files']));
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.field__errors', 'vollständigen Pfad');

        $this->client->submitForm('Speichern und weiter', $this->settings([
            'install_settings[mailTransport]' => 'smtp',
            'install_settings[mailFrom]' => '',
            'install_settings[smtpHost]' => '',
        ]));
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Für den Versand wird eine Absenderadresse gebraucht.');
        self::assertSelectorTextContains('main', 'Bitte gib den SMTP-Server an.');

        self::assertFileDoesNotExist($this->envFile);
    }

    public function testTheSettingsGoIntoTheSettingsFile(): void
    {
        $this->unlock();
        $this->client->request('GET', '/install/settings');
        self::assertSelectorCount(1, 'h1');
        self::assertInputValueSame('install_settings[dbHost]', 'localhost');

        $this->client->submitForm('Speichern und weiter', $this->settings([
            'install_settings[clubName]' => "Windsurfclub 'Luv' e. V.",
            'install_settings[timezone]' => 'Europe/Vienna',
            'install_settings[locale]' => 'en',
            'install_settings[mailTransport]' => 'smtp',
            'install_settings[mailFrom]' => 'fotos@verein.example',
            'install_settings[smtpHost]' => 'mail.verein.example',
            'install_settings[smtpPort]' => '587',
            'install_settings[smtpUser]' => 'fotos@verein.example',
            'install_settings[smtpPassword]' => 'se:cret/50% "$HOME"',
        ]));

        self::assertResponseRedirects('/install/account');
        self::assertDirectoryExists($this->storageDir);
        self::assertSame('0600', substr(\sprintf('%o', fileperms($this->envFile)), -4));

        $written = (new Dotenv())->parse((string) file_get_contents($this->envFile));
        $database = self::databaseOfTheTests();

        self::assertSame(
            \sprintf('mysql://%s:%s@%s:%d/%s?charset=utf8mb4', $database['user'], $database['password'], $database['host'], $database['port'], $database['name']),
            $written['DATABASE_URL'],
        );
        self::assertSame($this->storageDir, $written['STORAGE_DIR']);
        self::assertSame('Windsurfclub ’Luv’ e. V.', $written['APP_CLUB_NAME']);
        self::assertSame('Europe/Vienna', $written['APP_TIMEZONE']);
        self::assertSame('en', $written['APP_LOCALE']);
        self::assertSame('http://localhost', $written['APP_URL']);
        self::assertSame('smtp://fotos%40verein.example:se%3Acret%2F50%25%20%22%24HOME%22@mail.verein.example:587', $written['MAILER_DSN']);
        self::assertSame('fotos@verein.example', $written['MAILER_FROM']);
        self::assertIsString($written['APP_SECRET']);
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}\z/', $written['APP_SECRET']);
        self::assertIsString($written['CRON_TOKEN']);
        self::assertMatchesRegularExpression('/^[0-9a-f]{48}\z/', $written['CRON_TOKEN']);
        self::assertSame('0', $written['APP_INSTALLED']);
    }

    public function testTheLastStepCreatesTablesAndTheFirstAccountAndLocksTheInstaller(): void
    {
        file_put_contents($this->envFile, "APP_INSTALLED='0'\nCRON_TOKEN='kept'\n");
        self::dropAllTables();
        self::assertSame([], self::tableNames());

        $this->unlock();
        $this->client->request('GET', '/install/account');
        self::assertSelectorTextContains('h1', 'Erstes Konto');
        $this->client->submitForm('Installation abschließen', [
            'admin_create[email]' => 'vorstand@verein.example',
            'admin_create[password]' => 'correct horse battery',
        ]);

        self::assertResponseRedirects('/admin/login');
        self::assertFileDoesNotExist($this->codeFile, 'The code has done its job.');
        self::assertContains('admin_users', self::tableNames());
        self::assertContains('events', self::tableNames());
        self::assertSame(
            ['APP_INSTALLED' => '1', 'CRON_TOKEN' => 'kept'],
            (new Dotenv())->parse((string) file_get_contents($this->envFile)),
        );

        // The next request reads the new setting.
        $this->setEnv('APP_INSTALLED', '1');
        self::ensureKernelShutdown();
        $client = static::createClient(server: ['HTTP_ACCEPT_LANGUAGE' => 'de']);
        self::getContainer()->get('cache.rate_limiter')->clear();

        $client->request('GET', '/install');
        self::assertResponseStatusCodeSame(404);
        $client->request('GET', '/install/account');
        self::assertResponseStatusCodeSame(404);

        $client->request('GET', '/admin/login');
        $client->submitForm('Anmelden', ['email' => 'vorstand@verein.example', 'password' => 'correct horse battery']);
        self::assertResponseRedirects('/admin');
    }

    /**
     * Reads the code the way an admin does, from the file, and enters it.
     */
    private function unlock(): void
    {
        $this->client->request('GET', '/install');
        $this->client->submitForm('Weiter', ['code' => trim((string) file_get_contents($this->codeFile))]);
        self::assertResponseRedirects('/install');
        $this->client->followRedirect();
    }

    /**
     * @param array<string, string> $overrides
     *
     * @return array<string, string>
     */
    private function settings(array $overrides = []): array
    {
        $database = self::databaseOfTheTests();

        return $overrides + [
            'install_settings[dbHost]' => $database['host'],
            'install_settings[dbPort]' => (string) $database['port'],
            'install_settings[dbName]' => $database['name'],
            'install_settings[dbUser]' => $database['user'],
            'install_settings[dbPassword]' => $database['password'],
            'install_settings[storageDir]' => $this->storageDir,
            'install_settings[mailTransport]' => 'none',
        ];
    }

    /**
     * @return array{host: string, port: int, name: string, user: string, password: string}
     */
    private static function databaseOfTheTests(): array
    {
        $configured = $_SERVER['DATABASE_URL'] ?? null;
        \assert(\is_string($configured));
        $url = parse_url($configured);
        \assert(\is_array($url));

        return [
            'host' => $url['host'] ?? 'localhost',
            'port' => $url['port'] ?? 3306,
            // The test environment appends "_test" to the configured name.
            'name' => ltrim($url['path'] ?? '', '/').'_test',
            'user' => $url['user'] ?? '',
            'password' => $url['pass'] ?? '',
        ];
    }
}
