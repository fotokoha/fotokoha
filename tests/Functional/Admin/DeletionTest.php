<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Functional\Admin;

use Doctrine\DBAL\Connection;
use Fotokoha\Tests\Functional\Uploader\UploaderScenario;
use Fotokoha\Tests\Support\SampleMedia;
use Fotokoha\Tests\Support\TemporaryFolder;
use Symfony\Component\Filesystem\Filesystem;

final class DeletionTest extends AdminWebTestCase
{
    use UploaderScenario;

    private string $storage;
    private string $link;

    protected function setUp(): void
    {
        $this->storage = TemporaryFolder::fresh('storage');
        TemporaryFolder::fresh('chunks');
        TemporaryFolder::fresh('thumbnails');

        parent::setUp();

        $this->link = self::createEventLink();
        self::consent($this->client, $this->link, 'Anna');
        self::uploadFile($this->client, $this->link, SampleMedia::jpeg(), 'IMG_4711.jpg');
        $this->logIn();
    }

    public function testTheEventPageListsWhoUploaded(): void
    {
        $this->openEvent();

        self::assertSelectorTextContains('#uploaders-heading + .record-list', 'Anna');
        self::assertSelectorTextContains('#uploaders-heading + .record-list', '1 zum Abholen');
        self::assertSelectorNotExists('.record-list form', 'Nothing can be deleted while a file is waiting.');
        self::assertSelectorNotExists('#delete-heading', 'An open event offers no deletion.');
    }

    public function testAnUploaderIsForgottenAfterTheFilesWereCollected(): void
    {
        $this->collectEverything();
        $this->openEvent();

        $this->client->submitForm('Angaben löschen');
        $this->client->followRedirect();

        self::assertSelectorTextContains('.notice', 'Die Angaben zu dieser Person wurden gelöscht');
        self::assertSelectorTextContains('#uploaders-heading + p', 'Noch hat niemand etwas hochgeladen');
        self::assertSame(0, $this->rows('uploader_sessions'));
        self::assertSame(0, $this->rows('uploaded_files'));
        self::assertSame(1, $this->rows('events'));
    }

    public function testTheForgottenUploaderStartsAnewInTheirBrowser(): void
    {
        $this->collectEverything();
        $this->openEvent();
        $this->client->submitForm('Angaben löschen');

        $this->client->request('GET', $this->link.'/files');

        self::assertResponseRedirects($this->link);
    }

    public function testARecordWithFilesWaitingIsRefusedEvenWhenAskedDirectly(): void
    {
        // Anna's files are collected, Ben's are not.
        $this->collectEverything();
        self::consent($this->client, $this->link, 'Ben');
        self::uploadFile($this->client, $this->link, SampleMedia::jpeg(), 'IMG_4712.jpg');
        $this->openEvent();
        $ben = $this->value("SELECT id FROM uploader_sessions WHERE display_name = 'Ben'");
        $token = $this->client->getCrawler()->filter('.record-list form input[name="_token"]')->attr('value');
        self::assertCount(1, $this->client->getCrawler()->filter('.record-list form'), 'Only Anna can be deleted.');

        $this->client->request('POST', $this->eventPath().'/uploaders/'.$ben.'/remove', ['_token' => $token]);
        $this->client->followRedirect();

        self::assertSelectorTextContains('.notice--error', 'Im Ablageordner liegen noch Dateien dazu');
        self::assertSame(2, $this->rows('uploader_sessions'));
    }

    public function testAClosedEventWithNothingLeftIsDeleted(): void
    {
        $this->collectEverything();
        $this->openEvent();
        $this->client->submitForm('Veranstaltung schließen');
        $this->client->followRedirect();

        $this->client->submitForm('Veranstaltung löschen');

        self::assertResponseRedirects('/admin');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.notice', 'Die Veranstaltung wurde gelöscht');
        self::assertSame(0, $this->rows('events'));
        self::assertSame(0, $this->rows('uploader_sessions'));
        self::assertSame(0, $this->rows('uploaded_files'));

        $this->client->request('GET', $this->link);
        self::assertResponseStatusCodeSame(404);
    }

    public function testAClosedEventWithFilesWaitingSaysWhatToDoFirst(): void
    {
        $this->openEvent();
        $this->client->submitForm('Veranstaltung schließen');
        $this->client->followRedirect();

        self::assertSelectorTextContains('#delete-heading ~ .notice--error', 'Hole sie zuerst per FTP ab');
        self::assertSelectorNotExists('form[action$="/delete"]');

        self::assertFileExists($this->originalPath());
    }

    public function testDeletingNeedsTheCsrfToken(): void
    {
        $this->collectEverything();
        $this->openEvent();
        $sessionId = $this->value('SELECT id FROM uploader_sessions');

        $this->client->request('POST', $this->eventPath().'/delete');
        self::assertResponseStatusCodeSame(403);

        $this->client->request('POST', $this->eventPath().'/uploaders/'.$sessionId.'/remove');
        self::assertResponseStatusCodeSame(403);

        self::assertSame(1, $this->rows('uploader_sessions'));
    }

    private function openEvent(): void
    {
        $this->client->request('GET', $this->eventPath());
        self::assertResponseIsSuccessful();
    }

    private function eventPath(): string
    {
        return '/admin/events/'.$this->value('SELECT id FROM events');
    }

    private function collectEverything(): void
    {
        (new Filesystem())->remove($this->storage.'/sommerfest');
    }

    private function originalPath(): string
    {
        return $this->storage.'/sommerfest/'.$this->value('SELECT folder FROM uploader_sessions').'/IMG_4711.jpg';
    }

    private function rows(string $table): int
    {
        return (int) $this->value('SELECT COUNT(*) FROM '.$table);
    }

    private function value(string $sql): string
    {
        $value = self::getContainer()->get(Connection::class)->fetchOne($sql);

        return \is_scalar($value) ? (string) $value : '';
    }
}
