<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Http\Controller;

use Fotokoha\Infrastructure\System\DueTasksRunner;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The address a hoster's cron job calls: sends the digest when it is due
 * and cleans up. Calling it more often than needed does no harm.
 *
 * Hosters can only call a URL with GET, so this is the one route that
 * does work on a GET request. The secret token in the path stands in for
 * a login; without a configured token the address does not exist.
 */
#[AsController]
final readonly class CronController
{
    public function __construct(
        private DueTasksRunner $dueTasks,
        #[Autowire('%env(CRON_TOKEN)%')]
        #[\SensitiveParameter]
        private string $cronToken,
    ) {
    }

    #[Route('/cron/{token}', name: 'cron', requirements: ['token' => '[A-Za-z0-9_-]{32,128}'], methods: ['GET', 'POST'])]
    public function __invoke(#[\SensitiveParameter] string $token): Response
    {
        if ('' === $this->cronToken || !hash_equals($this->cronToken, $token)) {
            throw new NotFoundHttpException();
        }

        $this->dueTasks->run();

        return new Response("OK\n", Response::HTTP_OK, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'no-store',
        ]);
    }
}
