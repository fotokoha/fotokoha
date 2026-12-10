<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Functional\Admin;

final class EventAdministrationTest extends AdminWebTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->logIn();
    }

    public function testTheOverviewInvitesToCreateTheFirstEvent(): void
    {
        $this->client->request('GET', '/admin');

        self::assertSelectorTextContains('.card', 'Es gibt noch keine Veranstaltung');
    }

    public function testACreatedEventOffersTheTextToPassOn(): void
    {
        $this->createEvent();

        self::assertResponseRedirects();
        $this->client->followRedirect();

        self::assertSelectorTextContains('h1', 'Sommerfest');
        self::assertSelectorTextContains('.badge', 'Upload offen');
        self::assertSelectorTextContains('.path', '2026-07-04_sommerfest/');

        $shareText = $this->client->getCrawler()->filter('#share-text')->text();
        self::assertMatchesRegularExpression(
            '~^Fotos und Videos von „Sommerfest“ hochladen: http://localhost/u/[A-Za-z0-9_-]{22} – gültig bis \d{2}\.\d{2}\.\d{4}, \d{2}:\d{2} Uhr$~u',
            $shareText,
        );
    }

    public function testTheValidityIsShownInTheClubsTimeZone(): void
    {
        $this->createEvent(['event_create[validUntil]' => substr(self::inDays(10), 0, 10).'T18:30']);
        $this->client->followRedirect();

        self::assertStringContainsString(', 18:30 Uhr', $this->client->getCrawler()->filter('#share-text')->text());
    }

    public function testTheOverviewListsEventsWithTheirNumbers(): void
    {
        $this->createEvent();
        $this->client->request('GET', '/admin');

        self::assertSelectorTextContains('.event-list h2', 'Sommerfest');
        self::assertSelectorTextContains('.event-list', '04.07.2026');
        self::assertSelectorTextContains('.event-list', '0 zum Abholen');
        self::assertSelectorTextContains('.event-list', 'von 20');
    }

    public function testTheFormSuggestsAFreeFolderAndSaysWhereItWillLie(): void
    {
        $this->client->request('GET', '/admin/events/new');
        self::assertSelectorTextContains('form .path', '.tmp/test/storage/');
        $url = $this->client->getCrawler()->filter('#event_create_folder')->attr('data-folder-suggestion');
        self::assertSame('/admin/events/folder-suggestion', $url);

        self::assertSame('2026-07-04_sommerfest', $this->suggestion('Sommerfest', '2026-07-04'));
        self::assertSame('2026-07-04_fruehlingsfest-am-see', $this->suggestion('Frühlingsfest am See!', '2026-07-04'));
        self::assertNull($this->suggestion('', '2026-07-04'));
        self::assertNull($this->suggestion('Sommerfest', 'gestern'));

        $this->createEvent();
        self::assertSame('2026-07-04_sommerfest-2', $this->suggestion('Sommerfest', '2026-07-04'), 'The first name is taken now.');
    }

    public function testTwoEventsOfTheSameDayAndTitleGetFoldersOfTheirOwn(): void
    {
        $this->createEvent();
        $this->createEvent();

        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertSelectorTextContains('.path', '2026-07-04_sommerfest-2/');
    }

    public function testTheFolderOfANewEventExistsAtOnce(): void
    {
        $this->createEvent(['event_create[folder]' => 'fest-im-ordner']);

        self::assertDirectoryExists(\dirname(__DIR__, 3).'/.tmp/test/storage/fest-im-ordner');
    }

    public function testARefusedFormLeadsToTheFirstFieldInError(): void
    {
        $this->createEvent(['event_create[folder]' => 'Nicht Erlaubt', 'event_create[totalLimitGb]' => '0']);

        self::assertResponseStatusCodeSame(422);
        $marked = $this->client->getCrawler()->filter('[autofocus]');
        self::assertGreaterThanOrEqual(1, $marked->count());
        self::assertSame('event_create_folder', $marked->first()->attr('id'), 'The browser focuses the first of them.');
        self::assertSame('true', $marked->first()->attr('aria-invalid'));
    }

    private function suggestion(string $title, string $date): ?string
    {
        $this->client->request('GET', '/admin/events/folder-suggestion', ['title' => $title, 'date' => $date]);
        self::assertResponseIsSuccessful();
        $answer = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertIsArray($answer);

        return \is_string($answer['folder'] ?? null) ? $answer['folder'] : null;
    }

    public function testAFolderCanOnlyBeUsedByOneEvent(): void
    {
        $this->createEvent(['event_create[folder]' => 'fest']);
        $this->createEvent(['event_create[folder]' => 'fest']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.form-errors', 'Diesen Zielordner verwendet schon');
    }

    public function testAFolderMustNotLeaveTheStorage(): void
    {
        $this->createEvent(['event_create[folder]' => '../fest']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('#event_create_folder[aria-invalid="true"][aria-describedby~="event_create_folder_errors"]');
    }

    public function testALinkIsValidForThirtyDaysAtMost(): void
    {
        $this->createEvent(['event_create[validUntil]' => self::inDays(31)]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.field__errors', 'höchstens 30 Tage');
    }

    public function testALinkCannotEndInThePast(): void
    {
        $this->createEvent(['event_create[validUntil]' => self::inDays(-1)]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.field__errors', 'in der Zukunft');
    }

    public function testAnEventCanBeRenamedAndExtended(): void
    {
        $this->createEvent();
        $this->client->followRedirect();
        $this->client->clickLink('Bearbeiten');
        $this->client->submitForm('Speichern', [
            'event_edit[title]' => 'Sommerfest am See',
            'event_edit[validUntil]' => substr(self::inDays(20), 0, 10).'T20:00',
            'event_edit[totalLimitGb]' => '50',
        ]);

        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertSelectorTextContains('h1', 'Sommerfest am See');
        self::assertSelectorTextContains('.facts', 'von 50');
        self::assertStringContainsString(', 20:00 Uhr', $this->client->getCrawler()->filter('#share-text')->text());
    }

    public function testTheValidityCannotBeShortened(): void
    {
        $this->createEvent();
        $this->client->followRedirect();
        $this->client->clickLink('Bearbeiten');
        $this->client->submitForm('Speichern', ['event_edit[validUntil]' => self::inDays(5)]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.field__errors', 'nur verlängern');
    }

    public function testAClosedEventNoLongerOffersLinkOrChanges(): void
    {
        $this->createEvent();
        $this->client->followRedirect();
        $eventUrl = $this->client->getRequest()->getPathInfo();
        $this->client->submitForm('Veranstaltung schließen');

        self::assertResponseRedirects($eventUrl);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.badge', 'Geschlossen');
        self::assertSelectorNotExists('#share-text');
        self::assertSelectorNotExists('a[href$="/edit"]');

        $this->client->request('GET', $eventUrl.'/edit');
        self::assertResponseRedirects($eventUrl);
    }

    public function testClosingNeedsTheCsrfToken(): void
    {
        $this->createEvent();
        $this->client->followRedirect();
        $eventUrl = $this->client->getRequest()->getPathInfo();

        $this->client->request('POST', $eventUrl.'/close', ['_token' => 'forged']);
        self::assertResponseStatusCodeSame(403);

        $this->client->request('GET', $eventUrl);
        self::assertSelectorTextContains('.badge', 'Upload offen');
    }

    public function testAnUnknownEventIsNotFound(): void
    {
        $this->client->request('GET', '/admin/events/00000000-0000-4000-8000-000000000001');

        self::assertResponseStatusCodeSame(404);
    }
}
