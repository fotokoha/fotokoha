<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Http\EventListener;

use Fotokoha\Infrastructure\Http\Security\CspNonce;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Sends the security headers with every response.
 *
 * The policy allows nothing but the application's own files: no inline
 * script or style, no other origin, no framing. Uppy shows previews of
 * chosen pictures from blob: addresses, hence the exception for images.
 */
#[AsEventListener(event: KernelEvents::EXCEPTION, method: 'onException')]
#[AsEventListener(event: KernelEvents::RESPONSE, method: 'onResponse')]
final readonly class SecurityHeadersListener
{
    private const DEBUG_PAGE = '_debug_error_page';

    private const POLICY = [
        'default-src' => "'none'",
        'script-src' => "'self'",
        'style-src' => "'self'",
        'img-src' => "'self' data: blob:",
        'font-src' => "'self'",
        'connect-src' => "'self'",
        'form-action' => "'self'",
        'base-uri' => "'none'",
        'frame-ancestors' => "'none'",
    ];

    private const HEADERS = [
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'DENY',
        // An upload link is a secret: it must not travel to another site.
        // "same-origin" rather than "no-referrer", which would also turn
        // the Origin header of our own form posts into "null".
        'Referrer-Policy' => 'same-origin',
        'Permissions-Policy' => 'camera=(), geolocation=(), microphone=(), payment=()',
        'Cross-Origin-Opener-Policy' => 'same-origin',
        'Cross-Origin-Resource-Policy' => 'same-origin',
    ];

    public function __construct(
        #[Autowire('%kernel.debug%')]
        private bool $debug,
    ) {
    }

    /**
     * Symfony's error page for developers is built from inline script and
     * style. It only exists with debug switched on.
     */
    public function onException(ExceptionEvent $event): void
    {
        if ($this->debug) {
            $event->getRequest()->attributes->set(self::DEBUG_PAGE, true);
        }
    }

    public function onResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $headers = $event->getResponse()->headers;

        foreach (self::HEADERS as $name => $value) {
            if (!$headers->has($name)) {
                $headers->set($name, $value);
            }
        }

        if ($request->isSecure() && !$headers->has('Strict-Transport-Security')) {
            // This host only: the club's other subdomains are not ours to decide for.
            $headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        // A response that brings its own, stricter policy keeps it.
        if (!$headers->has('Content-Security-Policy') && !$request->attributes->has(self::DEBUG_PAGE)) {
            $headers->set('Content-Security-Policy', self::policy(CspNonce::issuedFor($request)));
        }
    }

    private static function policy(?string $nonce): string
    {
        $policy = self::POLICY;

        if (null !== $nonce) {
            $policy['script-src'] .= \sprintf(" 'nonce-%s'", $nonce);
        }

        $directives = [];

        foreach ($policy as $directive => $sources) {
            $directives[] = $directive.' '.$sources;
        }

        return implode('; ', $directives);
    }
}
