<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Functional\Uploader;

use Doctrine\DBAL\Connection;
use Fotokoha\Application\Port\EventRepository;
use Fotokoha\Application\UseCase\Event\CloseEvent;
use Fotokoha\Application\UseCase\Event\CloseEventHandler;
use Fotokoha\Application\UseCase\Event\CreateEvent;
use Fotokoha\Application\UseCase\Event\CreateEventHandler;
use Fotokoha\Tests\Functional\ResetsState;
use Fotokoha\Tests\Support\SampleMedia;
use Fotokoha\Tests\Support\TemporaryFolder;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * The tus endpoint as a client such as Uppy uses it.
 */
final class TusUploadTest extends WebTestCase
{
    use ResetsState;

    private const TUS = ['HTTP_TUS_RESUMABLE' => '1.0.0'];
    private const UNKNOWN_UPLOAD = '/00000000-0000-4000-8000-000000000001';

    private KernelBrowser $client;
    private string $link;
    private string $storage;

    protected function setUp(): void
    {
        $this->storage = TemporaryFolder::fresh('storage');
        TemporaryFolder::fresh('chunks');

        $this->client = static::createClient(server: ['HTTP_ACCEPT_LANGUAGE' => 'de']);
        self::resetDatabaseAndLimiters();
        $this->link = '/u/'.$this->createEvent();
        $this->startSession('Anna Müller');
    }

    public function testTheEndpointAnnouncesWhatItSupports(): void
    {
        $this->client->request('OPTIONS', $this->link.'/uploads');

        self::assertResponseStatusCodeSame(204);
        self::assertResponseHeaderSame('Tus-Version', '1.0.0');
        self::assertResponseHeaderSame('Tus-Extension', 'creation,termination');
        self::assertResponseHeaderSame('Tus-Max-Size', (string) (2 * 1024 ** 3));
    }

    public function testAFileArrivesInPiecesAndIsStoredUnchanged(): void
    {
        $picture = SampleMedia::jpeg(400, 300);
        $half = intdiv(\strlen($picture), 2);

        $upload = $this->create('Urlaub am See.JPG', \strlen($picture));
        self::assertResponseStatusCodeSame(201);
        self::assertResponseHeaderSame('Upload-Offset', '0');
        self::assertResponseHeaderSame('Tus-Resumable', '1.0.0');

        $this->patch($upload, 0, substr($picture, 0, $half));
        self::assertResponseStatusCodeSame(204);
        self::assertResponseHeaderSame('Upload-Offset', (string) $half);

        $this->client->request('HEAD', $upload, server: self::TUS);
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Upload-Offset', (string) $half);
        self::assertResponseHeaderSame('Upload-Length', (string) \strlen($picture));

        $this->patch($upload, $half, substr($picture, $half));
        self::assertResponseStatusCodeSame(204);
        self::assertResponseHeaderSame('Upload-Offset', (string) \strlen($picture));

        $stored = glob($this->storage.'/sommerfest/anna-mueller_*/Urlaub_am_See.jpg');
        self::assertIsArray($stored);
        self::assertCount(1, $stored);
        self::assertSame($picture, file_get_contents($stored[0]), 'The original stays bit-identical.');

        $record = self::getContainer()->get(Connection::class)->fetchAssociative('SELECT * FROM uploaded_files');
        self::assertIsArray($record);
        self::assertContains(hash('sha256', $picture), $record);
        self::assertContains('Urlaub am See.JPG', $record);
        self::assertSame([], $this->pendingUploads());

        $this->client->request('GET', $this->link.'/files');
        self::assertSelectorTextContains('#own-files h2', '1 Datei angekommen');
        self::assertSelectorTextContains('.file-grid', 'Urlaub am See.JPG');
    }

    public function testAnInterruptedClientLearnsWhereToContinue(): void
    {
        $picture = SampleMedia::jpeg();
        $upload = $this->create('a.jpg', \strlen($picture));
        $this->patch($upload, 0, substr($picture, 0, 100));

        $this->patch($upload, 0, substr($picture, 0, 100));
        self::assertResponseStatusCodeSame(409);

        $this->client->request('HEAD', $upload, server: self::TUS);
        self::assertResponseHeaderSame('Upload-Offset', '100');
        self::assertResponseHeaderSame('Cache-Control', 'no-store, private');

        $this->patch($upload, 100, substr($picture, 100));
        self::assertResponseStatusCodeSame(204);
        self::assertCount(1, $this->storedFiles());
    }

    public function testAFileThatIsNoPictureOrVideoLeavesNoTrace(): void
    {
        $script = '<?php system($_GET["c"]); ?>'.str_repeat(' ', 100);
        $upload = $this->create('holiday.jpg', \strlen($script));
        $this->patch($upload, 0, $script);

        self::assertResponseStatusCodeSame(415);
        self::assertResponseHeaderSame('X-Fotokoha-Error', 'rejected');
        self::assertSame([], $this->storedFiles());
        self::assertSame([], $this->pendingUploads());
        self::assertSame([], glob(\dirname($this->storage).'/chunks/*.part'));
    }

    public function testTheTypeFollowsTheContentNotTheName(): void
    {
        $video = SampleMedia::mp4();
        $this->patch($this->create('clip.exe', \strlen($video)), 0, $video);

        self::assertResponseStatusCodeSame(204);
        self::assertCount(1, (array) glob($this->storage.'/sommerfest/*/clip.mp4'));
    }

    public function testTwoFilesWithTheSameNameAreBothKept(): void
    {
        $first = SampleMedia::jpeg(10, 10);
        $second = SampleMedia::jpeg(20, 20);
        $this->patch($this->create('IMG_1.jpg', \strlen($first)), 0, $first);
        $this->patch($this->create('IMG_1.jpg', \strlen($second)), 0, $second);

        self::assertCount(2, $this->storedFiles());
    }

    public function testAFileOverTheLimitIsRefusedBeforeAnyByteIsSent(): void
    {
        $this->create('film.mp4', 2 * 1024 ** 3 + 1);

        self::assertResponseStatusCodeSame(413);
        self::assertResponseHeaderSame('X-Fotokoha-Error', 'limit-file');
        self::assertSame([], $this->pendingUploads());
    }

    public function testTheEventLimitCountsUploadsThatAreStillRunning(): void
    {
        $this->create('one.mp4', 600 * 1024 ** 2);
        self::assertResponseStatusCodeSame(201);

        $this->create('two.mp4', 600 * 1024 ** 2);
        self::assertResponseStatusCodeSame(413);
        self::assertResponseHeaderSame('X-Fotokoha-Error', 'limit-event');
    }

    public function testMoreDataThanAnnouncedEndsTheUpload(): void
    {
        $upload = $this->create('a.jpg', 10);
        $this->patch($upload, 0, str_repeat('x', 50));

        self::assertResponseStatusCodeSame(409);
        self::assertSame([], $this->pendingUploads());
    }

    public function testAnUploadCanBeCancelled(): void
    {
        $upload = $this->create('a.jpg', 1000);
        $this->patch($upload, 0, str_repeat('x', 500));

        $this->client->request('DELETE', $upload, server: self::TUS);
        self::assertResponseStatusCodeSame(204);

        $this->client->request('HEAD', $upload, server: self::TUS);
        self::assertResponseStatusCodeSame(404);
        self::assertSame([], glob(\dirname($this->storage).'/chunks/*.part'));
    }

    public function testRequestsWithoutTheProtocolHeaderAreRefused(): void
    {
        $this->client->request('POST', $this->link.'/uploads', server: ['HTTP_UPLOAD_LENGTH' => '100']);

        self::assertResponseStatusCodeSame(412);
        self::assertResponseHeaderSame('Tus-Version', '1.0.0');
        self::assertSame([], $this->pendingUploads());
    }

    public function testMalformedRequestsAreRefused(): void
    {
        $this->client->request('POST', $this->link.'/uploads', server: self::TUS + ['HTTP_UPLOAD_DEFER_LENGTH' => '1']);
        self::assertResponseStatusCodeSame(400);

        $upload = $this->create('a.jpg', 100);
        $this->client->request('PATCH', $upload, server: self::TUS + ['HTTP_UPLOAD_OFFSET' => '0', 'CONTENT_TYPE' => 'text/plain'], content: 'data');
        self::assertResponseStatusCodeSame(400);

        $this->client->request('HEAD', $this->link.'/uploads/not-an-id', server: self::TUS);
        self::assertResponseStatusCodeSame(404);
    }

    public function testWithoutASessionNothingCanBeUploaded(): void
    {
        $this->client->getCookieJar()->clear();
        $this->create('a.jpg', 100);

        self::assertResponseStatusCodeSame(404);
        self::assertResponseHeaderSame('X-Fotokoha-Error', 'no-session');
    }

    public function testAnotherUploaderCannotTouchTheUpload(): void
    {
        $upload = $this->create('a.jpg', 100);

        $this->client->getCookieJar()->clear();
        $this->startSession('Bernd');

        foreach (['HEAD', 'DELETE'] as $method) {
            $this->client->request($method, $upload, server: self::TUS);
            self::assertResponseStatusCodeSame(404);
        }

        $this->patch($upload, 0, 'data');
        self::assertResponseStatusCodeSame(404);

        $this->client->request('HEAD', $this->link.'/uploads'.self::UNKNOWN_UPLOAD, server: self::TUS);
        self::assertResponseStatusCodeSame(404, 'A foreign upload looks exactly like a missing one.');
        self::assertCount(1, $this->pendingUploads());
    }

    public function testAClosedEventTakesNoMoreUploads(): void
    {
        $upload = $this->create('a.jpg', 100);
        $event = self::getContainer()->get(EventRepository::class)->all()[0];
        self::getContainer()->get(CloseEventHandler::class)(new CloseEvent($event->id()->value));

        $this->create('b.jpg', 100);
        self::assertResponseStatusCodeSame(410);
        self::assertResponseHeaderSame('X-Fotokoha-Error', 'closed');

        $this->patch($upload, 0, 'data');
        self::assertResponseStatusCodeSame(410);

        $this->client->request('DELETE', $upload, server: self::TUS);
        self::assertResponseStatusCodeSame(204, 'Cancelling stays possible.');
    }

    public function testTheSessionPageOffersTheUploadArea(): void
    {
        $this->client->request('GET', $this->link.'/files');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('#uploader[data-endpoint="'.$this->link.'/uploads"]');
        self::assertSelectorExists('script[type="importmap"]');
        self::assertSelectorTextContains('#own-files', 'Noch nichts');
        // The link to the project in the footer is a link to follow, not
        // something the page loads.
        $withoutLinks = preg_replace('~<a [^>]*>~', '', (string) $this->client->getResponse()->getContent());
        self::assertStringNotContainsString('https://', (string) $withoutLinks, 'Nothing is loaded from elsewhere.');
    }

    /**
     * @return string the URL of the new upload, empty when it was refused
     */
    private function create(string $fileName, int $length): string
    {
        $this->client->request('POST', $this->link.'/uploads', server: self::TUS + [
            'HTTP_UPLOAD_LENGTH' => (string) $length,
            'HTTP_UPLOAD_METADATA' => 'filename '.base64_encode($fileName).',filetype '.base64_encode('image/jpeg'),
        ]);

        return Response::HTTP_CREATED === $this->client->getResponse()->getStatusCode()
            ? (string) $this->client->getResponse()->headers->get('Location')
            : '';
    }

    private function patch(string $upload, int $offset, string $data): void
    {
        $this->client->request('PATCH', $upload, server: self::TUS + [
            'HTTP_UPLOAD_OFFSET' => (string) $offset,
            'CONTENT_TYPE' => 'application/offset+octet-stream',
        ], content: $data);
    }

    private function startSession(string $name): void
    {
        $this->client->request('GET', $this->link.'?new=1');
        $this->client->submitForm('Weiter zum Hochladen', [
            'uploader_start[name]' => $name,
            'uploader_start[consent]' => '1',
        ]);
    }

    private function createEvent(): string
    {
        self::getContainer()->get(CreateEventHandler::class)(new CreateEvent(
            'Sommerfest',
            new \DateTimeImmutable('2026-07-04'),
            'sommerfest',
            new \DateTimeImmutable('+10 days'),
            1024 ** 3,
            'The club may use my pictures.',
        ));

        return self::getContainer()->get(EventRepository::class)->all()[0]->linkToken()->value;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function storedFiles(): array
    {
        return self::getContainer()->get(Connection::class)->fetchAllAssociative('SELECT id FROM uploaded_files');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function pendingUploads(): array
    {
        return self::getContainer()->get(Connection::class)->fetchAllAssociative('SELECT id FROM pending_uploads');
    }
}
