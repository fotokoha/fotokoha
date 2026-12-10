<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Functional\Uploader;

use Fotokoha\Tests\Functional\ResetsState;
use Fotokoha\Tests\Support\SampleMedia;
use Fotokoha\Tests\Support\TemporaryFolder;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The limits are those of config/packages/rate_limiter.yaml; announced
 * uploads have a smaller one in the test environment.
 */
final class RateLimitTest extends WebTestCase
{
    use ResetsState;
    use UploaderScenario;

    private const PROBE_LIMIT = 20;
    private const START_LIMIT = 60;
    private const UPLOAD_LIMIT = 30;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        TemporaryFolder::fresh('storage');
        TemporaryFolder::fresh('chunks');

        // Without debug, so the pages are those a visitor gets.
        $this->client = static::createClient(['debug' => false], ['HTTP_ACCEPT_LANGUAGE' => 'de']);
        self::resetDatabaseAndLimiters();
    }

    public function testGuessingLinksLocksTheAddressOutOfTheUploaderSide(): void
    {
        $link = self::createEventLink();

        for ($guess = 1; $guess <= self::PROBE_LIMIT; ++$guess) {
            $this->client->request('GET', '/u/'.str_pad((string) $guess, 22, 'x'));
            self::assertResponseStatusCodeSame(404);
        }

        $this->client->request('GET', '/u/'.str_repeat('y', 22));
        self::assertResponseStatusCodeSame(429);
        self::assertSelectorTextContains('h1', 'Bitte einen Moment Geduld');
        self::assertGreaterThan(0, (int) $this->client->getResponse()->headers->get('Retry-After'));

        $this->client->request('GET', $link);
        self::assertResponseStatusCodeSame(429, 'A real link no longer answers either, so guessing on reveals nothing.');

        $this->client->request('POST', $link.'/uploads', server: ['HTTP_TUS_RESUMABLE' => '1.0.0', 'HTTP_UPLOAD_LENGTH' => '10']);
        self::assertResponseStatusCodeSame(429);
        self::assertResponseHeaderSame('X-Fotokoha-Error', 'rate-limited');

        $this->client->request('GET', '/admin/login');
        self::assertResponseIsSuccessful();

        $this->client->request('GET', $link, server: ['REMOTE_ADDR' => '203.0.113.7']);
        self::assertResponseIsSuccessful();
    }

    public function testOpeningARealLinkOftenIsNoGuessing(): void
    {
        $link = self::createEventLink();
        self::consent($this->client, $link);

        for ($visit = 0; $visit <= self::PROBE_LIMIT; ++$visit) {
            $this->client->request('GET', $link);
            self::assertResponseIsSuccessful();
            // Nothing a running upload does counts as a guess: these
            // answers are the same for real and invented links.
            $this->client->request('HEAD', $link.'/uploads/00000000-0000-4000-8000-000000000001', server: ['HTTP_TUS_RESUMABLE' => '1.0.0']);
            self::assertResponseStatusCodeSame(404);
        }
    }

    public function testNewSessionsAreLimitedPerAddressAndLink(): void
    {
        $link = self::createEventLink();
        $otherLink = self::createEventLink('Weihnachtsfeier', 'weihnachtsfeier');

        for ($attempt = 1; $attempt <= self::START_LIMIT; ++$attempt) {
            $this->client->request('POST', $link, ['uploader_start' => ['name' => 'Anna']]);
            self::assertResponseStatusCodeSame(422);
        }

        $this->client->request('POST', $link, ['uploader_start' => ['name' => 'Anna']]);
        self::assertResponseStatusCodeSame(429);

        $this->client->request('GET', $link);
        self::assertResponseIsSuccessful();

        $this->client->request('POST', $otherLink, ['uploader_start' => ['name' => 'Anna']]);
        self::assertResponseStatusCodeSame(422);

        $this->client->request('POST', $link, ['uploader_start' => ['name' => 'Anna']], server: ['REMOTE_ADDR' => '203.0.113.7']);
        self::assertResponseStatusCodeSame(422);
    }

    public function testAnnouncingUploadsIsLimitedButRunningOnesContinue(): void
    {
        $link = self::createEventLink();
        self::consent($this->client, $link);
        $picture = SampleMedia::jpeg();

        $first = self::announceUpload($this->client, $link, \strlen($picture));
        self::assertResponseStatusCodeSame(201);

        for ($upload = 2; $upload <= self::UPLOAD_LIMIT; ++$upload) {
            self::announceUpload($this->client, $link, 10);
            self::assertResponseStatusCodeSame(201);
        }

        self::announceUpload($this->client, $link, 10);
        self::assertResponseStatusCodeSame(429);
        self::assertResponseHeaderSame('X-Fotokoha-Error', 'rate-limited');
        self::assertResponseHeaderSame('Tus-Resumable', '1.0.0');
        self::assertGreaterThan(0, (int) $this->client->getResponse()->headers->get('Retry-After'));

        $this->client->request('PATCH', $first, server: [
            'HTTP_TUS_RESUMABLE' => '1.0.0',
            'HTTP_UPLOAD_OFFSET' => '0',
            'CONTENT_TYPE' => 'application/offset+octet-stream',
        ], content: $picture);
        self::assertResponseStatusCodeSame(204);
    }
}
