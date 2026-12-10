<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Functional;

use Doctrine\DBAL\Connection;
use Fotokoha\Application\UseCase\Admin\RegisterAdmin;
use Fotokoha\Application\UseCase\Admin\RegisterAdminHandler;
use Fotokoha\Infrastructure\Install\UpdateCheck;
use Fotokoha\Tests\Functional\Uploader\UploaderScenario;
use Fotokoha\Tests\Support\SampleMedia;
use Fotokoha\Tests\Support\TemporaryFolder;
use Fotokoha\Tests\Support\UpdateChecks;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * The digest and the cleanup, triggered by the cron URL or, without a
 * cron job, by the first page request after 22:00.
 */
final class ScheduledWorkTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use ResetsState;
    use UploaderScenario;

    private const CRON = '/cron/test-cron-token-0123456789abcdefghij';

    private KernelBrowser $client;
    private string $chunks;

    protected function setUp(): void
    {
        TemporaryFolder::fresh('storage');
        $this->chunks = TemporaryFolder::fresh('chunks');

        $this->client = static::createClient(server: ['HTTP_ACCEPT_LANGUAGE' => 'de']);
        self::resetDatabaseAndLimiters();
        self::getContainer()->get(RegisterAdminHandler::class)(new RegisterAdmin('vorstand@verein.example', 'correct horse battery'));
    }

    public function testTheCronAddressNeedsItsSecret(): void
    {
        $this->client->request('GET', '/cron/'.str_repeat('x', 40));
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', '/cron/short');
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', self::CRON);
        self::assertResponseIsSuccessful();
        self::assertSame("OK\n", $this->client->getResponse()->getContent());
        self::assertResponseHeaderSame('Cache-Control', 'no-store, private');
    }

    public function testTheScheduledWorkLooksForANewerRelease(): void
    {
        $check = UpdateChecks::forRelease('1.0.0', UpdateChecks::latestIs('v1.0.1'));
        self::getContainer()->set(UpdateCheck::class, $check);

        $this->client->request('GET', self::CRON);

        self::assertResponseIsSuccessful();
        self::assertSame('1.0.1', $check->availableVersion());
    }

    public function testWithoutAConfiguredSecretThereIsNoCronAddress(): void
    {
        $configured = $_SERVER['CRON_TOKEN'];
        $_SERVER['CRON_TOKEN'] = $_ENV['CRON_TOKEN'] = '';

        try {
            self::ensureKernelShutdown();
            $client = static::createClient(server: ['HTTP_ACCEPT_LANGUAGE' => 'de']);
            $client->request('GET', self::CRON);

            self::assertResponseStatusCodeSame(404);
        } finally {
            $_SERVER['CRON_TOKEN'] = $_ENV['CRON_TOKEN'] = $configured;
        }
    }

    public function testTheCronJobSendsTheDigestOnceItIsDue(): void
    {
        $this->uploadOnePicture();

        $this->client->request('GET', self::CRON);
        self::assertEmailCount(0, message: 'Not before 22:00.');

        self::mockTime(self::nextDigestHour()->modify('+5 minutes'));
        $this->client->request('GET', self::CRON);

        self::assertEmailCount(1);
        $mail = self::getMailerMessage();
        self::assertNotNull($mail);
        self::assertEmailAddressContains($mail, 'To', 'vorstand@verein.example');
        self::assertEmailAddressContains($mail, 'From', 'fotokoha@localhost');
        self::assertEmailSubjectContains($mail, 'Fotokoha – 1 neue Datei');
        self::assertEmailTextBodyContains($mail, 'Sommerfest');
        self::assertEmailTextBodyContains($mail, 'Neue Uploader: 1');
        self::assertEmailTextBodyContains($mail, 'http://localhost/admin');

        $this->client->request('GET', self::CRON);
        self::assertEmailCount(0, message: 'Once per evening.');
    }

    public function testWithoutACronJobTheFirstPageRequestAfterTenDoesTheWork(): void
    {
        $this->uploadOnePicture();
        $stale = self::announceUpload($this->client, $this->link(), 10, 'never-finished.jpg');
        self::assertCount(1, $this->pendingUploads());

        self::mockTime(self::nextDigestHour()->modify('+1 day +5 minutes'));

        // Requests of a running upload do not trigger it.
        $this->client->request('HEAD', $stale, server: ['HTTP_TUS_RESUMABLE' => '1.0.0']);
        self::assertEmailCount(0);
        self::assertCount(1, $this->pendingUploads());

        $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertEmailCount(1);
        self::assertSame([], $this->pendingUploads(), 'Unfinished uploads older than a day are removed.');

        $this->client->request('GET', '/');
        self::assertEmailCount(0);
    }

    public function testNoMailOnADayWithoutUploads(): void
    {
        self::createEventLink();

        self::mockTime(self::nextDigestHour()->modify('+5 minutes'));
        $this->client->request('GET', self::CRON);

        self::assertResponseIsSuccessful();
        self::assertEmailCount(0);
    }

    public function testTheCronJobRemovesStaleUploads(): void
    {
        $link = self::createEventLink();
        self::consent($this->client, $link);
        self::announceUpload($this->client, $link, 10);
        self::assertCount(1, (array) glob($this->chunks.'/*.part'));

        self::mockTime('+23 hours');
        $this->client->request('GET', self::CRON);
        self::assertCount(1, $this->pendingUploads());

        self::mockTime('+25 hours');
        $this->client->request('GET', self::CRON);
        self::assertSame([], $this->pendingUploads());
        self::assertSame([], glob($this->chunks.'/*.part'));
    }

    private ?string $link = null;

    private function link(): string
    {
        return $this->link ??= self::createEventLink();
    }

    private function uploadOnePicture(): void
    {
        self::consent($this->client, $this->link());
        self::uploadFile($this->client, $this->link(), SampleMedia::jpeg());
    }

    /**
     * The next 22:00 in the club's zone.
     */
    private static function nextDigestHour(): \DateTimeImmutable
    {
        $now = new \DateTimeImmutable('now', new \DateTimeZone('Europe/Berlin'));
        $today = $now->setTime(22, 0);

        return $today > $now ? $today : $today->modify('+1 day');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function pendingUploads(): array
    {
        return self::getContainer()->get(Connection::class)->fetchAllAssociative('SELECT id FROM pending_uploads');
    }
}
