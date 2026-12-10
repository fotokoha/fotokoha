<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Install;

use Fotokoha\Application\Port\Clock;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Asks GitHub about once a day which release is the latest, so the
 * System page and the digest can say that an update is waiting. Nothing
 * is downloaded: updating stays the admin's act, by FTP.
 *
 * The request carries nothing about this installation. A server that
 * may not connect outwards simply never learns of a newer version.
 */
final readonly class UpdateCheck
{
    public const RELEASES_PAGE = 'https://github.com/fotokoha/fotokoha/releases';

    private const LATEST_RELEASE = 'https://api.github.com/repos/fotokoha/fotokoha/releases/latest';
    private const STATE_FILE = 'update-check.json';
    /** A little under a day, so an evening run is never just too early. */
    private const SECONDS_BETWEEN_CHECKS = 20 * 3600;
    private const TIMEOUT_SECONDS = 5;

    public function __construct(
        private HttpClientInterface $http,
        private Clock $clock,
        private string $projectDir,
        private string $cacheDir,
        private bool $updateCheck,
    ) {
    }

    /**
     * Only a release knows its version; a working copy has nothing to compare.
     */
    public function isEnabled(): bool
    {
        return $this->updateCheck && null !== $this->comparableVersion();
    }

    /**
     * A release whose admin has chosen not to ask.
     */
    public function isSwitchedOff(): bool
    {
        return !$this->updateCheck && null !== $this->comparableVersion();
    }

    /**
     * Part of the scheduled work. Never throws: an unreachable GitHub is
     * no fault of this installation and must not disturb anything else.
     */
    public function refresh(): void
    {
        if (!$this->isEnabled()) {
            return;
        }

        $now = $this->clock->now()->getTimestamp();
        $state = $this->state();

        if (null !== $state['checkedAt'] && $now - $state['checkedAt'] < self::SECONDS_BETWEEN_CHECKS && $now >= $state['checkedAt']) {
            return;
        }

        $latest = $this->fetchLatest();

        $this->remember([
            'checkedAt' => $now,
            // A failed attempt keeps what was learned before.
            'latest' => \is_string($latest) ? $latest : $state['latest'],
            'failed' => false === $latest,
        ]);
    }

    /**
     * The version to update to, or null when this one is the latest known.
     */
    public function availableVersion(): ?string
    {
        $installed = $this->comparableVersion();
        $latest = $this->state()['latest'];

        if (!$this->updateCheck || null === $installed || null === $latest) {
            return null;
        }

        return version_compare($latest, $installed, '>') ? $latest : null;
    }

    public function lastCheckedAt(): ?\DateTimeImmutable
    {
        $checkedAt = $this->state()['checkedAt'];

        return null === $checkedAt ? null : (new \DateTimeImmutable('@'.$checkedAt));
    }

    public function lastCheckFailed(): bool
    {
        return $this->state()['failed'];
    }

    /**
     * Built here, not taken from the answer: a page of this project and nothing else.
     */
    public static function releasePage(string $version): string
    {
        return self::RELEASES_PAGE.'/tag/v'.$version;
    }

    /**
     * @return string|false|null the version, null when the project has
     *                           published no release, false when the
     *                           question could not be answered
     */
    private function fetchLatest(): string|false|null
    {
        try {
            $response = $this->http->request('GET', self::LATEST_RELEASE, [
                'headers' => [
                    'Accept' => 'application/vnd.github+json',
                    'User-Agent' => 'Fotokoha',
                ],
                'timeout' => self::TIMEOUT_SECONDS,
                'max_duration' => 2 * self::TIMEOUT_SECONDS,
                'max_redirects' => 2,
            ]);

            if (404 === $response->getStatusCode()) {
                return null;
            }

            if (200 !== $response->getStatusCode()) {
                return false;
            }

            $release = json_decode($response->getContent(), true, 16, \JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return false;
        }

        $tag = \is_array($release) ? ($release['tag_name'] ?? null) : null;

        return \is_string($tag) ? (self::versionOfTag($tag) ?? false) : false;
    }

    /**
     * "v1.2.3" becomes "1.2.3". Anything else is not a release of ours.
     */
    private static function versionOfTag(string $tag): ?string
    {
        return 1 === preg_match('/^v?(\d{1,5}\.\d{1,5}\.\d{1,5})\z/', $tag, $match) ? $match[1] : null;
    }

    /**
     * A release candidate such as "1.0.0-rc2" compares as PHP compares
     * versions: older than "1.0.0".
     */
    private function comparableVersion(): ?string
    {
        $version = ReleaseVersion::of($this->projectDir);

        return null !== $version && 1 === preg_match('/^\d+\.\d+\.\d+/', $version) ? $version : null;
    }

    /**
     * @return array{checkedAt: ?int, latest: ?string, failed: bool}
     */
    private function state(): array
    {
        $file = $this->stateFile();
        $stored = is_file($file) ? json_decode((string) @file_get_contents($file), true) : null;
        $stored = \is_array($stored) ? $stored : [];

        $checkedAt = $stored['checkedAt'] ?? null;
        $latest = $stored['latest'] ?? null;

        return [
            'checkedAt' => \is_int($checkedAt) ? $checkedAt : null,
            'latest' => \is_string($latest) ? self::versionOfTag($latest) : null,
            'failed' => true === ($stored['failed'] ?? false),
        ];
    }

    /**
     * @param array{checkedAt: int, latest: ?string, failed: bool} $state
     */
    private function remember(array $state): void
    {
        $file = $this->stateFile();
        $draft = $file.'.'.bin2hex(random_bytes(4));

        if (!is_dir($this->cacheDir)) {
            @mkdir($this->cacheDir, 0o775, true);
        }

        // Written beside and moved into place, so a parallel request
        // never reads half a file.
        if (false === @file_put_contents($draft, json_encode($state)) || !@rename($draft, $file)) {
            @unlink($draft);
        }
    }

    private function stateFile(): string
    {
        return $this->cacheDir.'/'.self::STATE_FILE;
    }
}
