<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\System;

use Fotokoha\Application\UseCase\Maintenance\RunDueTasksHandler;
use Fotokoha\Infrastructure\Install\StaleCaches;
use Fotokoha\Infrastructure\Install\UpdateCheck;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Cache\PruneableInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * What the cron URL and the page-request fallback both call: the
 * scheduled work of the application plus the housekeeping only this
 * layer knows about.
 */
final readonly class DueTasksRunner
{
    public function __construct(
        private RunDueTasksHandler $runDueTasks,
        #[Autowire(service: 'cache.rate_limiter')]
        private CacheItemPoolInterface $limiterStates,
        private StaleCaches $staleCaches,
        private UpdateCheck $updateCheck,
    ) {
    }

    public function isDue(): bool
    {
        return $this->runDueTasks->isDue();
    }

    public function run(): void
    {
        // Rate limiting works with hashed IP addresses. The file cache
        // only drops expired entries when asked to.
        if ($this->limiterStates instanceof PruneableInterface) {
            $this->limiterStates->prune();
        }

        $this->staleCaches->remove();
        // Before the digest, so tonight's mail can already mention it.
        $this->updateCheck->refresh();

        ($this->runDueTasks)();
    }
}
