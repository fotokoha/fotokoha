<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Http\Security;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The one-time value that lets a page run its own inline script under the
 * Content Security Policy. Only the import map of the upload page needs it.
 */
final readonly class CspNonce
{
    private const ATTRIBUTE = '_csp_nonce';

    public function __construct(private RequestStack $requests)
    {
    }

    /**
     * The same value for the whole request, created on first use.
     */
    public function forCurrentRequest(): string
    {
        $request = $this->requests->getMainRequest() ?? throw new \LogicException('A nonce belongs to a request.');
        $nonce = self::issuedFor($request);

        if (null === $nonce) {
            $nonce = base64_encode(random_bytes(18));
            $request->attributes->set(self::ATTRIBUTE, $nonce);
        }

        return $nonce;
    }

    public static function issuedFor(Request $request): ?string
    {
        $nonce = $request->attributes->get(self::ATTRIBUTE);

        return \is_string($nonce) ? $nonce : null;
    }
}
