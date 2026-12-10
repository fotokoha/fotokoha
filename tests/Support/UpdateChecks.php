<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Support;

use Fotokoha\Application\Port\Clock;
use Fotokoha\Infrastructure\Install\UpdateCheck;
use Fotokoha\Tests\Double\MutableClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * An update check for an installation that believes to be a release of
 * the given version, with GitHub played by canned answers.
 */
final class UpdateChecks
{
    /**
     * @param callable|iterable<MockResponse>|MockResponse|null $github
     */
    public static function forRelease(string $installed, callable|iterable|MockResponse|null $github, ?Clock $clock = null, bool $enabled = true): UpdateCheck
    {
        $folder = TemporaryFolder::fresh('update-check');
        file_put_contents($folder.'/VERSION', $installed."\n");

        return new UpdateCheck(new MockHttpClient($github), $clock ?? new MutableClock(), $folder, $folder.'/cache', $enabled);
    }

    public static function latestIs(string $tag): MockResponse
    {
        return new MockResponse(json_encode(['tag_name' => $tag, 'html_url' => 'https://elsewhere.example/'], \JSON_THROW_ON_ERROR), ['http_code' => 200]);
    }
}
