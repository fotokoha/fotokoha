<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Functional;

use Fotokoha\Tests\Functional\Uploader\UploaderScenario;
use Fotokoha\Tests\Support\TemporaryFolder;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class SecurityHeadersTest extends WebTestCase
{
    use ResetsState;
    use UploaderScenario;

    private const POLICY = "default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self' data: blob:; font-src 'self'; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'";

    private KernelBrowser $client;

    protected function setUp(): void
    {
        TemporaryFolder::fresh('storage');
        TemporaryFolder::fresh('chunks');

        $this->client = static::createClient(server: ['HTTP_ACCEPT_LANGUAGE' => 'de']);
        self::resetDatabaseAndLimiters();
    }

    public function testEveryPageCarriesTheSecurityHeaders(): void
    {
        foreach (['/', '/admin/login'] as $page) {
            $this->client->request('GET', $page);

            self::assertResponseIsSuccessful();
            self::assertResponseHeaderSame('Content-Security-Policy', self::POLICY);
            self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
            self::assertResponseHeaderSame('X-Frame-Options', 'DENY');
            self::assertResponseHeaderSame('Referrer-Policy', 'same-origin');
            self::assertResponseHeaderSame('Permissions-Policy', 'camera=(), geolocation=(), microphone=(), payment=()');
            self::assertResponseHeaderSame('Cross-Origin-Opener-Policy', 'same-origin');
            self::assertResponseHeaderSame('Cross-Origin-Resource-Policy', 'same-origin');
            self::assertResponseNotHasHeader('Strict-Transport-Security');
        }
    }

    public function testOverHttpsTheBrowserIsToldToStayThere(): void
    {
        $this->client->request('GET', '/', server: ['HTTPS' => 'on']);

        self::assertResponseHeaderSame('Strict-Transport-Security', 'max-age=31536000');
    }

    public function testNoPageNeedsInlineScriptOrStyle(): void
    {
        $link = self::createEventLink();

        foreach (['/', '/admin/login', $link] as $page) {
            $crawler = $this->client->request('GET', $page);

            self::assertCount(0, $crawler->filter('script:not([src])'), $page);
            self::assertCount(0, $crawler->filter('style, [style]'), $page);
            self::assertCount(0, $crawler->filter('[onclick], [onsubmit], [onload]'), $page);
        }
    }

    public function testTheUploadPageAllowsItsImportMapByNonceOnly(): void
    {
        $link = self::createEventLink();
        self::consent($this->client, $link);

        $crawler = $this->client->request('GET', $link.'/files');
        self::assertResponseIsSuccessful();

        $inlineScripts = $crawler->filter('script:not([src])');
        self::assertGreaterThanOrEqual(2, \count($inlineScripts), 'The import map and the module that starts the entry points.');
        $nonces = array_unique($inlineScripts->each(static fn ($script): string => (string) $script->attr('nonce')));
        self::assertCount(1, $nonces);
        self::assertGreaterThanOrEqual(24, \strlen($nonces[0]));
        self::assertResponseHeaderSame(
            'Content-Security-Policy',
            str_replace("script-src 'self'", "script-src 'self' 'nonce-".$nonces[0]."'", self::POLICY),
        );

        // Style sheets are linked as files. Importing them from JavaScript
        // would make AssetMapper load them through "data:" scripts, which
        // the policy does not allow.
        self::assertCount(3, $crawler->filter('link[rel="stylesheet"]'));
        self::assertStringNotContainsString(".css'", (string) file_get_contents(\dirname(__DIR__, 2).'/assets/upload.js'));
        self::assertCount(0, $crawler->filter('style, [style]'));

        $this->client->request('GET', $link.'/files');
        self::assertStringNotContainsString($nonces[0], (string) $this->client->getResponse()->headers->get('Content-Security-Policy'));
    }

    public function testTheErrorPagesOfTheLiveSiteCarryThePolicy(): void
    {
        self::ensureKernelShutdown();
        $client = static::createClient(['debug' => false], ['HTTP_ACCEPT_LANGUAGE' => 'de']);
        $client->request('GET', '/no-such-page');

        self::assertResponseStatusCodeSame(404);
        self::assertResponseHeaderSame('Content-Security-Policy', self::POLICY);
        self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
    }

    public function testTheDevelopersErrorPageIsLeftWorking(): void
    {
        $this->client->request('GET', '/no-such-page');

        self::assertResponseStatusCodeSame(404);
        self::assertResponseNotHasHeader('Content-Security-Policy');
        self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
    }
}
