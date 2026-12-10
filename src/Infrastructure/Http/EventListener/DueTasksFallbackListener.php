<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Http\EventListener;

use Fotokoha\Infrastructure\System\DueTasksRunner;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\TerminateEvent;

/**
 * Scheduled work without a cron job: the first page request after the
 * digest hour does it, after its own response has been sent.
 *
 * Where a cron job calls the cron URL, this finds nothing left to do.
 */
#[AsEventListener]
final readonly class DueTasksFallbackListener
{
    /** Requests that come in bulk during an upload; a page view follows soon enough. */
    private const SKIPPED_ROUTE_PREFIXES = ['uploader_tus_', 'uploader_thumbnail'];

    public function __construct(
        private DueTasksRunner $dueTasks,
        private LoggerInterface $logger,
        private bool $installed,
    ) {
    }

    public function __invoke(TerminateEvent $event): void
    {
        $request = $event->getRequest();
        $route = $request->attributes->get('_route');

        if (!$event->isMainRequest() || !$request->isMethod('GET') || !\is_string($route) || 'cron' === $route) {
            return;
        }

        // Not while the installer or a pending update keeps the site closed.
        if (!$this->installed || !$event->getResponse()->isSuccessful()) {
            return;
        }

        foreach (self::SKIPPED_ROUTE_PREFIXES as $prefix) {
            if (str_starts_with($route, $prefix)) {
                return;
            }
        }

        try {
            if ($this->dueTasks->isDue()) {
                $this->dueTasks->run();
            }
        } catch (\Throwable $error) {
            // The visitor already has the page; the next request tries again.
            $this->logger->error('Scheduled work failed: {message}', ['message' => $error->getMessage(), 'exception' => $error]);
        }
    }
}
