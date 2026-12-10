<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Functional\Uploader;

use Doctrine\DBAL\Connection;
use Fotokoha\Application\Port\EventRepository;
use Fotokoha\Application\UseCase\Event\CloseEvent;
use Fotokoha\Application\UseCase\Event\CloseEventHandler;
use Fotokoha\Application\UseCase\Event\CreateEvent;
use Fotokoha\Application\UseCase\Event\CreateEventHandler;
use Fotokoha\Infrastructure\Http\Uploader\SessionCookie;
use Fotokoha\Tests\Functional\ResetsState;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Cookie;

final class UploaderEntryTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use ResetsState;

    private const RIGHTS = "The club may use my pictures.\nI took them myself.";

    private KernelBrowser $client;
    private string $link;

    protected function setUp(): void
    {
        $this->client = static::createClient(server: ['HTTP_ACCEPT_LANGUAGE' => 'de']);
        self::resetDatabaseAndLimiters();
        $this->link = '/u/'.$this->createEvent('Sommerfest', 'sommerfest');
    }

    public function testAnUnknownOrMalformedLinkIsNotFound(): void
    {
        $this->client->request('GET', '/u/'.str_repeat('x', 22));
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', '/u/short');
        self::assertResponseStatusCodeSame(404);
    }

    public function testTheLinkPageIntroducesTheEventAndAsksForConsent(): void
    {
        $this->client->request('GET', $this->link);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Sommerfest');
        self::assertSelectorCount(1, 'h1');
        self::assertSelectorTextContains('.facts', '4. Juli 2026');
        self::assertSelectorTextContains('.rights-text', 'The club may use my pictures.');
        self::assertSelectorCount(1, '.rights-text br');
        self::assertSelectorExists('input[type="checkbox"][name="uploader_start[consent]"][required]');
        self::assertSelectorNotExists('.notice--hint');
        self::assertNull($this->client->getCookieJar()->get(SessionCookie::NAME, $this->link));
    }

    public function testWithoutConsentNoSessionStarts(): void
    {
        $this->client->request('GET', $this->link);
        $csrfToken = $this->client->getCrawler()->filter('#uploader_start__token')->attr('value');
        $this->client->request('POST', $this->link, ['uploader_start' => ['name' => 'Anna', '_token' => $csrfToken]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.field__errors', 'Bitte stimme der Rechteerklärung zu');
        self::assertSelectorExists('#uploader_start_consent[aria-invalid="true"]');
        self::assertSame(0, $this->sessionCount());
    }

    public function testConsentCannotBeForgedFromAnotherSite(): void
    {
        $this->client->request('POST', $this->link, ['uploader_start' => ['name' => 'Anna', 'consent' => '1']]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->sessionCount());
    }

    public function testConsentStartsASessionThatOnlyTheBrowserKnows(): void
    {
        $this->start('Anna Müller', attribution: true);

        self::assertResponseRedirects($this->link.'/files');

        $cookie = $this->client->getCookieJar()->get(SessionCookie::NAME, $this->link);
        self::assertNotNull($cookie);
        self::assertTrue($cookie->isHttpOnly());
        self::assertSame($this->link, $cookie->getPath());
        self::assertSame(Cookie::SAMESITE_LAX, $cookie->getSameSite());
        self::assertGreaterThanOrEqual(43, \strlen($cookie->getValue()), 'A 256 bit token.');

        $stored = self::getContainer()->get(Connection::class)->fetchAssociative('SELECT * FROM uploader_sessions');
        self::assertIsArray($stored);
        self::assertNotContains($cookie->getValue(), $stored, 'Only the hash of the token is stored.');
        self::assertIsString($stored['folder']);
        self::assertMatchesRegularExpression('/^anna-mueller_[0-9a-f]{4}\z/', $stored['folder']);

        $this->client->followRedirect();
        self::assertSelectorTextContains('h2', 'Du lädst hoch als „Anna Müller“');
        self::assertSelectorTextContains('.card', 'mit diesem Namen genannt werden');
    }

    public function testWithoutANameTheUploaderGetsAOneOffName(): void
    {
        $this->start('');
        $this->client->followRedirect();

        self::assertMatchesRegularExpression('/„gast-[a-z]+-[a-z]+“/u', $this->client->getCrawler()->filter('h2')->text());
        self::assertSelectorTextContains('.card', 'nicht mit Namen genannt');
    }

    public function testAReturningBrowserChoosesBetweenContinuingAndStartingAnew(): void
    {
        $this->start('Anna');
        $this->client->request('GET', $this->link);

        self::assertSelectorTextContains('h2', 'Willkommen zurück, Anna');

        $this->client->clickLink('Weitermachen');
        self::assertSelectorTextContains('h2', 'Du lädst hoch als „Anna“');

        $this->client->request('GET', $this->link);
        $this->client->clickLink('Neu beginnen');
        self::assertSelectorTextContains('.notice--hint', 'Was du als „Anna“ hochgeladen hast');

        $this->client->submitForm('Weiter zum Hochladen', [
            'uploader_start[name]' => 'Bernd',
            'uploader_start[consent]' => '1',
        ]);
        $this->client->followRedirect();

        self::assertSelectorTextContains('h2', 'Du lädst hoch als „Bernd“');
        self::assertSame(2, $this->sessionCount(), 'The earlier session stays for the admin.');
    }

    public function testASessionBelongsToOneEventOnly(): void
    {
        $this->start('Anna');
        $other = '/u/'.$this->createEvent('Herbstfest', 'herbstfest');

        $this->client->request('GET', $other.'/files');
        self::assertResponseRedirects($other);

        $this->client->followRedirect();
        self::assertSelectorExists('form[name="uploader_start"]');
    }

    public function testTheSessionPageNeedsASession(): void
    {
        $this->client->request('GET', $this->link.'/files');

        self::assertResponseRedirects($this->link);
    }

    public function testAClosedEventTakesNothingMore(): void
    {
        $this->start('Anna');
        $event = self::getContainer()->get(EventRepository::class)->all()[0];
        self::getContainer()->get(CloseEventHandler::class)(new CloseEvent($event->id()->value));

        $this->client->request('GET', $this->link);
        self::assertResponseStatusCodeSame(410);
        self::assertSelectorTextContains('.notice--error', 'keine Fotos und Videos mehr angenommen');
        self::assertSelectorNotExists('form');

        $this->client->request('GET', $this->link.'/files');
        self::assertResponseRedirects($this->link);
    }

    public function testAnExpiredLinkTakesNothingMore(): void
    {
        $this->client->request('GET', $this->link);
        $form = $this->client->getCrawler()->selectButton('Weiter zum Hochladen')->form([
            'uploader_start[consent]' => '1',
        ]);

        self::mockTime('+11 days');
        $this->client->submit($form);

        self::assertSame(0, $this->sessionCount());
        self::assertResponseStatusCodeSame(410);
        self::assertSelectorTextContains('.notice--error', 'Dieser Link ist abgelaufen');
    }

    public function testABrowserInsideAnAppIsWarned(): void
    {
        $this->client->request('GET', $this->link, server: [
            'HTTP_USER_AGENT' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) Mobile/15E148 WhatsApp/24.20.79',
        ]);

        self::assertSelectorTextContains('.notice--hint', 'im normalen Browser');
    }

    private function start(string $name, bool $attribution = false): void
    {
        $this->client->request('GET', $this->link);
        $this->client->submitForm('Weiter zum Hochladen', [
            'uploader_start[name]' => $name,
            'uploader_start[consent]' => '1',
        ] + ($attribution ? ['uploader_start[attribution]' => '1'] : []));
    }

    /**
     * @return string the link token
     */
    private function createEvent(string $title, string $folder): string
    {
        $eventId = self::getContainer()->get(CreateEventHandler::class)(new CreateEvent(
            $title,
            new \DateTimeImmutable('2026-07-04'),
            $folder,
            new \DateTimeImmutable('+10 days'),
            20 * 1024 ** 3,
            self::RIGHTS,
        ));

        foreach (self::getContainer()->get(EventRepository::class)->all() as $event) {
            if ($event->id()->equals($eventId)) {
                return $event->linkToken()->value;
            }
        }

        self::fail('The event was not stored.');
    }

    private function sessionCount(): int
    {
        return \count(self::getContainer()->get(Connection::class)->fetchAllAssociative('SELECT id FROM uploader_sessions'));
    }
}
