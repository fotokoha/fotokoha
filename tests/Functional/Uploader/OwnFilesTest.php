<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Functional\Uploader;

use Doctrine\DBAL\Connection;
use Fotokoha\Application\Port\EventRepository;
use Fotokoha\Application\UseCase\Event\CreateEvent;
use Fotokoha\Application\UseCase\Event\CreateEventHandler;
use Fotokoha\Tests\Functional\ResetsState;
use Fotokoha\Tests\Support\SampleMedia;
use Fotokoha\Tests\Support\TemporaryFolder;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Filesystem\Filesystem;

/**
 * What happens around an uploaded file: README and sidecar for the admin,
 * preview and deletion for the uploader, and "collected" once the admin
 * has taken the file away.
 */
final class OwnFilesTest extends WebTestCase
{
    use ResetsState;

    private const TUS = ['HTTP_TUS_RESUMABLE' => '1.0.0'];

    private KernelBrowser $client;
    private string $link;
    private string $storage;

    protected function setUp(): void
    {
        $this->storage = TemporaryFolder::fresh('storage');
        TemporaryFolder::fresh('chunks');
        TemporaryFolder::fresh('thumbnails');

        $this->client = static::createClient(server: ['HTTP_ACCEPT_LANGUAGE' => 'de']);
        self::resetDatabaseAndLimiters();

        self::getContainer()->get(CreateEventHandler::class)(new CreateEvent(
            'Sommerfest',
            new \DateTimeImmutable('2026-07-04'),
            'sommerfest',
            new \DateTimeImmutable('+10 days'),
            1024 ** 3,
            'The club may use my pictures.',
        ));
        $this->link = '/u/'.self::getContainer()->get(EventRepository::class)->all()[0]->linkToken()->value;
    }

    public function testTheAdminFindsReadmeAndSidecarNextToTheOriginal(): void
    {
        $this->startSession('Anna Müller', attribution: true);
        $picture = SampleMedia::jpeg(300, 200);
        $this->upload('IMG_4711.jpg', $picture);

        $folder = $this->uploaderFolder();
        self::assertSame(['IMG_4711.jpg', 'IMG_4711.jpg.xmp', 'README.md'], self::namesIn($folder));
        self::assertSame($picture, file_get_contents($folder.'/IMG_4711.jpg'));

        $readme = (string) file_get_contents($folder.'/README.md');
        self::assertStringContainsString('Hochgeladen von: Anna Müller', $readme);
        self::assertStringContainsString('> The club may use my pictures.', $readme);
        self::assertStringContainsString(hash('sha256', $picture), $readme);
        self::assertStringContainsString('<photoshop:Credit>Anna Müller</photoshop:Credit>', (string) file_get_contents($folder.'/IMG_4711.jpg.xmp'));
    }

    public function testWithoutAttributionThereIsNoSidecar(): void
    {
        $this->startSession('Anna Müller', attribution: false);
        $this->upload('IMG_4711.jpg', SampleMedia::jpeg());

        self::assertSame(['IMG_4711.jpg', 'README.md'], self::namesIn($this->uploaderFolder()));
    }

    public function testTheUploaderSeesPreviewsOfOwnFilesOnly(): void
    {
        $this->startSession('Anna');
        $this->upload('IMG_4711.jpg', SampleMedia::jpeg(2000, 1000));
        $this->upload('clip.mp4', SampleMedia::mp4());

        $crawler = $this->client->request('GET', $this->link.'/files');
        self::assertSelectorTextContains('#own-files h2', '2 Dateien angekommen');
        self::assertCount(1, $crawler->filter('.file-card img'), 'The video shows a symbol instead.');
        $thumbnail = (string) $crawler->filter('.file-card img')->attr('src');

        $this->client->request('GET', $thumbnail);
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'image/jpeg');
        self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
        self::assertResponseHeaderSame('Content-Security-Policy', "default-src 'none'", 'Stricter than the policy of the pages, and kept.');
        self::assertStringContainsString('private', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        $size = getimagesizefromstring((string) $this->client->getResponse()->getContent());
        self::assertIsArray($size);
        self::assertSame([480, 240], [$size[0], $size[1]], 'A re-encoded preview, not the original.');

        $this->client->getCookieJar()->clear();
        $this->client->request('GET', $thumbnail);
        self::assertResponseStatusCodeSame(404);

        $this->startSession('Bernd');
        $this->client->request('GET', $thumbnail);
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', $this->link.'/files');
        self::assertSelectorTextContains('#own-files', 'Noch nichts');
    }

    public function testTheOriginalCannotBeFetched(): void
    {
        $this->startSession('Anna');
        $this->upload('IMG_4711.jpg', SampleMedia::jpeg());
        $thumbnail = (string) $this->client->request('GET', $this->link.'/files')->filter('.file-card img')->attr('src');

        foreach (['', '/original', '/download', '/IMG_4711.jpg'] as $suffix) {
            $this->client->request('GET', str_replace('/thumbnail', $suffix, $thumbnail));
            self::assertResponseStatusCodeSame(404);
        }
    }

    public function testADeletedFileIsGoneEverywhere(): void
    {
        $this->startSession('Anna', attribution: true);
        $this->upload('IMG_4711.jpg', SampleMedia::jpeg(10, 10));
        $this->upload('IMG_4712.jpg', SampleMedia::jpeg(20, 20));
        $folder = $this->uploaderFolder();

        $this->client->request('GET', $this->link.'/files');
        $thumbnail = (string) $this->client->getCrawler()->filter('.file-card img')->first()->attr('src');
        $this->client->submit($this->client->getCrawler()->filter('.file-card form')->first()->form());

        self::assertResponseRedirects($this->link.'/files');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.notice--success', 'Die Datei ist gelöscht.');
        self::assertSelectorTextContains('#own-files h2', '1 Datei angekommen');

        self::assertSame(['IMG_4712.jpg', 'IMG_4712.jpg.xmp', 'README.md'], self::namesIn($folder));
        self::assertStringNotContainsString('IMG\_4711', (string) file_get_contents($folder.'/README.md'));
        self::assertSame(['deleted_by_uploader', 'stored'], $this->statuses());

        $this->client->request('GET', $thumbnail);
        self::assertResponseStatusCodeSame(404);
    }

    public function testDeletingNeedsTheCsrfTokenAndTheOwnSession(): void
    {
        $this->startSession('Anna');
        $this->upload('IMG_4711.jpg', SampleMedia::jpeg());
        $this->client->request('GET', $this->link.'/files');
        $form = $this->client->getCrawler()->filter('.file-card form')->form();
        $action = $form->getUri();

        $this->client->request('POST', $action, ['_token' => 'forged']);
        self::assertResponseStatusCodeSame(403);

        $this->client->getCookieJar()->clear();
        $this->startSession('Bernd');
        $this->upload('other.jpg', SampleMedia::jpeg(20, 20));
        $this->client->request('GET', $this->link.'/files');
        $ownToken = $this->client->getCrawler()->filter('.file-card form input[name="_token"]')->attr('value');
        $this->client->request('POST', $action, ['_token' => $ownToken]);
        self::assertResponseStatusCodeSame(404, 'A foreign file looks like a missing one.');

        self::assertSame(['stored', 'stored'], $this->statuses());
        self::assertContains('IMG_4711.jpg', self::namesIn($this->storage.'/sommerfest/'.$this->folderOf('anna')));
    }

    public function testAFileTheAdminTookAwayCountsAsCollected(): void
    {
        $this->startSession('Anna');
        $this->upload('IMG_4711.jpg', SampleMedia::jpeg(10, 10));
        $this->upload('IMG_4712.jpg', SampleMedia::jpeg(20, 20));
        $folder = $this->uploaderFolder();

        unlink($folder.'/IMG_4711.jpg');

        $this->client->request('GET', $this->link.'/files');
        self::assertSelectorTextContains('#own-files h2', '1 Datei angekommen');
        self::assertSelectorTextNotContains('#own-files', 'IMG_4711.jpg');
        self::assertSame(['collected', 'stored'], $this->statuses());
    }

    public function testAWholeFolderTakenAwayIsCollectedAndStaysAway(): void
    {
        $this->startSession('Anna', attribution: true);
        $this->upload('IMG_4711.jpg', SampleMedia::jpeg(10, 10));
        $folder = $this->uploaderFolder();

        (new Filesystem())->remove($folder);

        $this->client->request('GET', $this->link.'/files');
        self::assertSelectorTextContains('#own-files', 'Noch nichts');
        self::assertSame(['collected'], $this->statuses());
        self::assertDirectoryDoesNotExist($folder);

        // Uploading again starts a fresh folder with only the new file.
        $this->upload('IMG_4713.jpg', SampleMedia::jpeg(30, 30));
        self::assertSame(['IMG_4713.jpg', 'IMG_4713.jpg.xmp', 'README.md'], self::namesIn($folder));
        self::assertStringNotContainsString('4711', (string) file_get_contents($folder.'/README.md'));
    }

    private function startSession(string $name, bool $attribution = false): void
    {
        $this->client->request('GET', $this->link.'?new=1');
        $this->client->submitForm('Weiter zum Hochladen', [
            'uploader_start[name]' => $name,
            'uploader_start[consent]' => '1',
        ] + ($attribution ? ['uploader_start[attribution]' => '1'] : []));
    }

    private function upload(string $fileName, string $content): void
    {
        $this->client->request('POST', $this->link.'/uploads', server: self::TUS + [
            'HTTP_UPLOAD_LENGTH' => (string) \strlen($content),
            'HTTP_UPLOAD_METADATA' => 'filename '.base64_encode($fileName),
        ]);
        self::assertResponseStatusCodeSame(201);

        $this->client->request('PATCH', (string) $this->client->getResponse()->headers->get('Location'), server: self::TUS + [
            'HTTP_UPLOAD_OFFSET' => '0',
            'CONTENT_TYPE' => 'application/offset+octet-stream',
        ], content: $content);
        self::assertResponseStatusCodeSame(204);
    }

    /**
     * The folder of the most recently started session.
     */
    private function uploaderFolder(): string
    {
        $folder = self::getContainer()->get(Connection::class)->fetchOne('SELECT folder FROM uploader_sessions ORDER BY started_at DESC, id DESC');
        self::assertIsString($folder);

        return $this->storage.'/sommerfest/'.$folder;
    }

    private function folderOf(string $namePrefix): string
    {
        $folder = self::getContainer()->get(Connection::class)->fetchOne('SELECT folder FROM uploader_sessions WHERE folder LIKE ?', [$namePrefix.'%']);
        self::assertIsString($folder);

        return $folder;
    }

    /**
     * @return list<string>
     */
    private function statuses(): array
    {
        $statuses = self::getContainer()->get(Connection::class)->fetchFirstColumn('SELECT status FROM uploaded_files ORDER BY status');

        return array_map(static fn (mixed $status): string => \is_string($status) ? $status : '', $statuses);
    }

    /**
     * @return list<string>
     */
    private static function namesIn(string $folder): array
    {
        $names = array_values(array_diff((array) scandir($folder), ['.', '..']));
        sort($names);

        return array_map(static fn (mixed $name): string => \is_string($name) ? $name : '', $names);
    }
}
