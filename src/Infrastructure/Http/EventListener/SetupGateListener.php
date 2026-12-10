<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Http\EventListener;

use Fotokoha\Infrastructure\Install\SchemaMigrator;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Keeps the application closed until it can work.
 *
 * Before the installation every address leads to the installer; after
 * it, the installer no longer exists. And while a freshly uploaded
 * version still waits for its database migrations, the admin area leads
 * to the update page and everything else asks for a little patience.
 *
 * Runs after the router and before the firewall, which would already
 * need the database.
 */
#[AsEventListener(priority: 24)]
final readonly class SetupGateListener
{
    private const INSTALLER_ROUTE_PREFIX = 'install_';
    private const UPDATE_ROUTE = 'admin_update';
    private const ALWAYS_OPEN_ROUTE = 'about';

    public function __construct(
        private bool $installed,
        private SchemaMigrator $schema,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        $route = $event->getRequest()->attributes->get('_route');

        if (!$event->isMainRequest() || !\is_string($route)) {
            return;
        }

        // What the name means needs neither settings nor database.
        if (self::ALWAYS_OPEN_ROUTE === $route) {
            return;
        }

        $forInstaller = str_starts_with($route, self::INSTALLER_ROUTE_PREFIX);

        if (!$this->installed) {
            if (!$forInstaller) {
                $event->setResponse(new RedirectResponse($this->urls->generate('install_start')));
            }

            return;
        }

        if ($forInstaller) {
            throw new NotFoundHttpException('The installation is complete.');
        }

        if (self::UPDATE_ROUTE === $route || $this->schema->isUpToDate()) {
            return;
        }

        if (str_starts_with($route, 'admin_')) {
            $event->setResponse(new RedirectResponse($this->urls->generate(self::UPDATE_ROUTE)));

            return;
        }

        throw new ServiceUnavailableHttpException(300, 'Database migrations are pending.');
    }
}
