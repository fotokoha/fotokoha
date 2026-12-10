<?php

declare(strict_types=1);

namespace Fotokoha\Application\UseCase\Maintenance;

use Fotokoha\Application\Port\AppStateStore;
use Fotokoha\Application\Port\Clock;
use Fotokoha\Application\Port\Mutex;

/**
 * The one entry point for scheduled work. A cron URL calls it when the
 * host offers cron jobs; otherwise ordinary page requests do. It is safe
 * to call at any time and as often as wanted.
 *
 * The digest is due once the configured hour has passed. It covers
 * everything since the previous digest, so no upload is left out when a
 * run comes late or a day is skipped.
 *
 * Several requests may find the digest due at the same moment. Only the
 * one that claims the period under the lock sends it.
 */
final readonly class RunDueTasksHandler
{
    private const LAST_DIGEST_KEY = 'digest.covered_until';

    public function __construct(
        private Clock $clock,
        private AppStateStore $state,
        private SendDigestHandler $sendDigest,
        private CleanUpStaleUploadsHandler $cleanUp,
        private Mutex $mutex,
        private string $timezone = 'Europe/Berlin',
        private int $digestHour = 22,
    ) {
    }

    public function __invoke(): void
    {
        ($this->cleanUp)();

        $period = $this->mutex->synchronized('due-tasks', $this->claimDigestPeriod(...));

        if (null !== $period) {
            ($this->sendDigest)($period);
        }
    }

    /**
     * Cheap enough to ask on a page request: without a cron job, the
     * first request after the digest hour does the work.
     */
    public function isDue(): bool
    {
        $coveredUntil = $this->coveredUntil();

        return null === $coveredUntil || $coveredUntil < $this->latestDigestTime();
    }

    private function claimDigestPeriod(): ?SendDigest
    {
        $boundary = $this->latestDigestTime();
        $coveredUntil = $this->coveredUntil();

        if (null !== $coveredUntil && $coveredUntil >= $boundary) {
            return null;
        }

        // Remember first: a failing mail server must not make every
        // following request try again and slow the site down.
        $this->state->set(self::LAST_DIGEST_KEY, $boundary->format(\DATE_ATOM));

        return new SendDigest($coveredUntil ?? $boundary->sub(new \DateInterval('P1D')), $boundary);
    }

    private function latestDigestTime(): \DateTimeImmutable
    {
        $now = $this->clock->now()->setTimezone(new \DateTimeZone($this->timezone));
        $today = $now->setTime($this->digestHour, 0);

        return $today <= $now ? $today : $today->sub(new \DateInterval('P1D'));
    }

    private function coveredUntil(): ?\DateTimeImmutable
    {
        $stored = $this->state->get(self::LAST_DIGEST_KEY);

        if (null === $stored) {
            return null;
        }

        $parsed = \DateTimeImmutable::createFromFormat(\DATE_ATOM, $stored);

        return false === $parsed ? null : $parsed;
    }
}
