<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Integration\Install;

use Fotokoha\Infrastructure\Install\UpdateCheck;
use Fotokoha\Tests\Double\MutableClock;
use Fotokoha\Tests\Support\TemporaryFolder;
use Fotokoha\Tests\Support\UpdateChecks;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class UpdateCheckTest extends TestCase
{
    public function testANewerReleaseIsAnnounced(): void
    {
        $check = UpdateChecks::forRelease('1.0.0', UpdateChecks::latestIs('v1.1.0'));

        self::assertTrue($check->isEnabled());
        self::assertNull($check->availableVersion());
        self::assertNull($check->lastCheckedAt());

        $check->refresh();

        self::assertSame('1.1.0', $check->availableVersion());
        self::assertFalse($check->lastCheckFailed());
        self::assertSame('2026-12-06 08:00', $check->lastCheckedAt()?->format('Y-m-d H:i'));
        self::assertSame('https://github.com/fotokoha/fotokoha/releases/tag/v1.1.0', UpdateCheck::releasePage('1.1.0'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function nothingNewer(): iterable
    {
        yield 'the same version' => ['1.1.0', 'v1.1.0'];
        yield 'an older release' => ['1.2.0', 'v1.1.9'];
        yield 'numbers, not text' => ['1.10.0', 'v1.9.0'];
    }

    #[DataProvider('nothingNewer')]
    public function testTheLatestOrANewerInstallationHearsNothing(string $installed, string $tag): void
    {
        $check = UpdateChecks::forRelease($installed, UpdateChecks::latestIs($tag));

        $check->refresh();

        self::assertNull($check->availableVersion());
        self::assertNotNull($check->lastCheckedAt());
    }

    public function testAReleaseCandidateIsOlderThanItsRelease(): void
    {
        $check = UpdateChecks::forRelease('1.0.0-rc3', UpdateChecks::latestIs('v1.0.0'));

        $check->refresh();

        self::assertSame('1.0.0', $check->availableVersion());
    }

    public function testTheRequestSaysNothingAboutTheInstallation(): void
    {
        $seen = [];
        $check = UpdateChecks::forRelease('1.0.0', static function (string $method, string $url, array $options) use (&$seen): MockResponse {
            $seen = [$method, $url, $options['headers'] ?? [], $options['body'] ?? '', $options['query'] ?? []];

            return UpdateChecks::latestIs('v1.0.0');
        });

        $check->refresh();

        self::assertSame('GET', $seen[0]);
        self::assertSame('https://api.github.com/repos/fotokoha/fotokoha/releases/latest', $seen[1]);
        self::assertSame(['Accept: application/vnd.github+json', 'User-Agent: Fotokoha'], $seen[2]);
        self::assertSame('', $seen[3]);
        self::assertSame([], $seen[4]);
    }

    public function testGitHubIsAskedOnceADayHoweverOftenTheWorkRuns(): void
    {
        $requests = new \ArrayObject();
        $clock = new MutableClock('2026-12-06 22:00:00');
        $check = UpdateChecks::forRelease('1.0.0', static function (string $method, string $url) use ($requests): MockResponse {
            $requests->append($url);

            return UpdateChecks::latestIs(1 === \count($requests) ? 'v1.0.0' : 'v1.0.1');
        }, $clock);

        $check->refresh();
        $clock->advance('PT1H');
        $check->refresh();
        $clock->advance('PT18H');
        $check->refresh();

        self::assertCount(1, $requests);
        self::assertNull($check->availableVersion());

        // The next evening, even a few minutes early.
        $clock->set('2026-12-07 21:55:00');
        $check->refresh();

        self::assertCount(2, $requests);
        self::assertSame('1.0.1', $check->availableVersion());
    }

    /**
     * @return iterable<string, array{MockResponse|\Closure}>
     */
    public static function uselessAnswers(): iterable
    {
        yield 'rate limited' => [new MockResponse('{}', ['http_code' => 403])];
        yield 'server error' => [new MockResponse('oops', ['http_code' => 500])];
        yield 'not JSON' => [new MockResponse('<html>', ['http_code' => 200])];
        yield 'no tag' => [new MockResponse('{"name":"x"}', ['http_code' => 200])];
        yield 'a tag that is no version' => [UpdateChecks::latestIs('v2.0.0/../../evil')];
        yield 'a tag with a newline' => [UpdateChecks::latestIs("v2.0.0\n")];
        yield 'a pre-release name' => [UpdateChecks::latestIs('v2.0.0-beta1')];
        yield 'unreachable' => [static fn () => throw new TransportException('Could not resolve host.')];
    }

    #[DataProvider('uselessAnswers')]
    public function testAnAnswerThatIsOfNoUseIsNotedAndNothingElse(MockResponse|\Closure $answer): void
    {
        $check = UpdateChecks::forRelease('1.0.0', $answer);

        $check->refresh();

        self::assertNull($check->availableVersion());
        self::assertTrue($check->lastCheckFailed());
        self::assertNotNull($check->lastCheckedAt(), 'A failed attempt is not repeated with every run.');
    }

    public function testAProjectWithoutAnyReleaseIsNoFailure(): void
    {
        $check = UpdateChecks::forRelease('1.0.0-rc1', new MockResponse('{"message":"Not Found"}', ['http_code' => 404]));

        $check->refresh();

        self::assertNull($check->availableVersion());
        self::assertFalse($check->lastCheckFailed());
        self::assertNotNull($check->lastCheckedAt());
    }

    public function testAFailedAttemptKeepsWhatWasKnown(): void
    {
        $clock = new MutableClock();
        $check = UpdateChecks::forRelease('1.0.0', [UpdateChecks::latestIs('v1.1.0'), new MockResponse('', ['http_code' => 500])], $clock);

        $check->refresh();
        $clock->advance('P1D');
        $check->refresh();

        self::assertSame('1.1.0', $check->availableVersion());
        self::assertTrue($check->lastCheckFailed());
    }

    public function testSwitchedOffNobodyIsAsked(): void
    {
        $requests = 0;
        $check = UpdateChecks::forRelease('1.0.0', static function () use (&$requests): MockResponse {
            ++$requests;

            return UpdateChecks::latestIs('v9.0.0');
        }, enabled: false);

        $check->refresh();

        self::assertFalse($check->isEnabled());
        self::assertTrue($check->isSwitchedOff());
        self::assertSame(0, $requests);
        self::assertNull($check->availableVersion());
    }

    public function testAWorkingCopyHasNoVersionToCompare(): void
    {
        $requests = 0;
        $folder = TemporaryFolder::fresh('update-check');
        $check = new UpdateCheck(new MockHttpClient(static function () use (&$requests): MockResponse {
            ++$requests;

            return UpdateChecks::latestIs('v9.0.0');
        }), new MutableClock(), $folder, $folder.'/cache', true);

        $check->refresh();

        self::assertFalse($check->isEnabled());
        self::assertSame(0, $requests);
    }

    public function testADamagedStateFileIsTreatedAsNoState(): void
    {
        $check = UpdateChecks::forRelease('1.0.0', UpdateChecks::latestIs('v1.1.0'));
        $folder = \dirname(__DIR__, 3).'/.tmp/test/update-check/cache';
        mkdir($folder);
        file_put_contents($folder.'/update-check.json', '{"checkedAt":"soon","latest":"9.9.9; rm -rf","failed":"yes"');

        self::assertNull($check->availableVersion());
        self::assertNull($check->lastCheckedAt());
        self::assertFalse($check->lastCheckFailed());

        $check->refresh();

        self::assertSame('1.1.0', $check->availableVersion());
    }
}
