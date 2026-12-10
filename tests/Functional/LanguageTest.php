<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Functional;

use Fotokoha\Tests\Functional\Uploader\UploaderScenario;
use Fotokoha\Tests\Support\SampleMedia;
use Fotokoha\Tests\Support\TemporaryFolder;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Pages follow the visitor's browser. What is written for the club stays
 * in the club's language, which is German in the tests.
 */
final class LanguageTest extends WebTestCase
{
    use ResetsState;
    use UploaderScenario;

    private KernelBrowser $client;
    private string $storage;

    protected function setUp(): void
    {
        $this->storage = TemporaryFolder::fresh('storage');
        TemporaryFolder::fresh('chunks');

        $this->client = static::createClient(server: ['HTTP_ACCEPT_LANGUAGE' => 'de']);
        self::resetDatabaseAndLimiters();
    }

    public function testTheHeaderShowsTheClubsNameBesideTheLogo(): void
    {
        $this->client->request('GET', '/admin/login');
        self::assertSelectorNotExists('.site-header__club', 'No name configured, nothing shown.');

        $_SERVER['APP_CLUB_NAME'] = $_ENV['APP_CLUB_NAME'] = 'Windsurfclub <Luv> e. V.';

        try {
            self::ensureKernelShutdown();
            $client = static::createClient(server: ['HTTP_ACCEPT_LANGUAGE' => 'de']);
            $client->request('GET', '/admin/login');

            self::assertSelectorTextSame('.site-header .site-header__club', 'Windsurfclub <Luv> e. V.');
            self::assertSelectorCount(1, 'h1');
        } finally {
            $_SERVER['APP_CLUB_NAME'] = $_ENV['APP_CLUB_NAME'] = '';
        }
    }

    public function testWithoutAPreferenceThePagesAreInTheClubsLanguage(): void
    {
        $this->client->setServerParameter('HTTP_ACCEPT_LANGUAGE', '');
        $this->client->request('GET', '/');

        self::assertSelectorExists('html[lang="de"]');
        self::assertSelectorTextContains('h1', 'Fotos und Videos hochladen');
        self::assertResponseHeaderSame('Content-Language', 'de');
    }

    public function testAnEnglishBrowserGetsEnglishPages(): void
    {
        $this->client->setServerParameter('HTTP_ACCEPT_LANGUAGE', 'en-GB,en;q=0.9,de;q=0.5');
        $this->client->request('GET', '/');

        self::assertSelectorExists('html[lang="en"]');
        self::assertSelectorTextContains('h1', 'Upload photos and videos');
        self::assertSelectorTextContains('.skip-link', 'Skip to content');
        self::assertResponseHeaderSame('Content-Language', 'en');

        $this->client->request('GET', '/admin/login');
        self::assertSelectorTextContains('h1', 'Log in');
    }

    public function testALanguageWeDoNotSpeakFallsBackToTheClubsLanguage(): void
    {
        $this->client->setServerParameter('HTTP_ACCEPT_LANGUAGE', 'fr-FR,fr;q=0.9');
        $this->client->request('GET', '/');

        self::assertSelectorExists('html[lang="de"]');
    }

    public function testAnEnglishUploaderIsServedInEnglishButTheClubsFilesStayInItsLanguage(): void
    {
        $link = self::createEventLink();
        $this->client->setServerParameter('HTTP_ACCEPT_LANGUAGE', 'en');

        $this->client->request('GET', $link);
        self::assertSelectorTextContains('#rights-heading', 'Rights declaration');
        self::assertSelectorTextContains('.facts', 'July 4, 2026');
        $this->client->submitForm('Continue to upload', ['uploader_start[name]' => 'Anna', 'uploader_start[consent]' => '1']);
        self::assertResponseRedirects($link.'/files');

        self::uploadFile($this->client, $link, SampleMedia::jpeg());

        $this->client->request('GET', $link.'/files');
        self::assertSelectorTextContains('#own-files h2', '1 file arrived');
        self::assertSelectorTextContains('#who-heading', 'You are uploading as “Anna”');

        $readmes = glob($this->storage.'/sommerfest/anna_*/README.md');
        self::assertIsArray($readmes);
        self::assertCount(1, $readmes);
        $readme = (string) file_get_contents($readmes[0]);
        self::assertStringContainsString('Hochgeladen von', $readme);
        self::assertStringNotContainsString('Uploaded by', $readme);
    }
}
