<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Http\EventListener;

use Fotokoha\Infrastructure\Http\Controller\Uploader\TusController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\RateLimiter\RateLimit;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Rate limiting for everything below /u/{token}, per IP address and link.
 *
 * Three things are counted: links that turned out not to exist, new
 * sessions, and announced uploads. The link page is the only place that
 * tells whether a link exists, so that is where guesses are counted; an
 * address that guessed too often is refused on all uploader routes.
 *
 * Addresses are only kept as keyed hashes and only for the limiter's
 * interval.
 */
#[AsEventListener(event: KernelEvents::REQUEST, method: 'onRequest', priority: 16)]
#[AsEventListener(event: KernelEvents::RESPONSE, method: 'onResponse')]
final readonly class UploaderRateLimitListener
{
    public const ERROR_CODE = 'rate-limited';

    private const ROUTE_PREFIX = 'uploader_';
    private const TUS_ROUTE_PREFIX = 'uploader_tus_';
    private const ROUTES_REVEALING_A_LINK = ['uploader_entry', 'uploader_session'];

    public function __construct(
        private RateLimiterFactoryInterface $uploaderProbeLimiter,
        private RateLimiterFactoryInterface $uploaderStartLimiter,
        private RateLimiterFactoryInterface $uploaderUploadLimiter,
        #[Autowire('%kernel.secret%')]
        #[\SensitiveParameter]
        private string $secret,
    ) {
    }

    public function onRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        $route = self::uploaderRouteOf($request);

        if (!$event->isMainRequest() || null === $route) {
            return;
        }

        $refusal = $this->refusalFor($request, $route);

        if (null === $refusal) {
            return;
        }

        $retryAfter = max(1, $refusal->getRetryAfter()->getTimestamp() - time());

        if (!str_starts_with($route, self::TUS_ROUTE_PREFIX)) {
            throw new TooManyRequestsHttpException($retryAfter);
        }

        $event->setResponse(new Response(self::ERROR_CODE, Response::HTTP_TOO_MANY_REQUESTS, [
            'Tus-Resumable' => '1.0.0',
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Retry-After' => (string) $retryAfter,
            TusController::ERROR_HEADER => self::ERROR_CODE,
        ]));
    }

    public function onResponse(ResponseEvent $event): void
    {
        $request = $event->getRequest();

        if ($event->isMainRequest()
            && Response::HTTP_NOT_FOUND === $event->getResponse()->getStatusCode()
            && \in_array(self::uploaderRouteOf($request), self::ROUTES_REVEALING_A_LINK, true)
        ) {
            $this->uploaderProbeLimiter->create($this->keyFor($request))->consume();
        }
    }

    private function refusalFor(Request $request, string $route): ?RateLimit
    {
        // Asking for no token changes nothing; it only reads the state.
        $probes = $this->uploaderProbeLimiter->create($this->keyFor($request))->consume(0);

        if ($probes->getRemainingTokens() < 1) {
            return $probes;
        }

        $limiter = match (true) {
            'uploader_entry' === $route && $request->isMethod('POST') => $this->uploaderStartLimiter,
            'uploader_tus_create' === $route => $this->uploaderUploadLimiter,
            default => null,
        };

        $limit = $limiter?->create($this->keyFor($request, $request->attributes->getString('token')))->consume();

        return null === $limit || $limit->isAccepted() ? null : $limit;
    }

    private function keyFor(Request $request, string $linkToken = ''): string
    {
        return hash_hmac('sha256', ($request->getClientIp() ?? '')."\n".$linkToken, $this->secret);
    }

    private static function uploaderRouteOf(Request $request): ?string
    {
        $route = $request->attributes->get('_route');

        return \is_string($route) && str_starts_with($route, self::ROUTE_PREFIX) ? $route : null;
    }
}
