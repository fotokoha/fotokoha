<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Http\Uploader;

use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;

/**
 * The cookie that lets a browser find its uploader session again.
 *
 * It is scoped to the path of one upload link, so a browser keeps one
 * session per event and never sends the token anywhere else.
 */
final class SessionCookie
{
    public const NAME = 'fotokoha_uploader';

    public static function read(Request $request): ?string
    {
        $token = $request->cookies->get(self::NAME);

        return \is_string($token) && '' !== $token ? $token : null;
    }

    /**
     * @param \DateTimeImmutable $expiresAt when the link stops being valid; the session is of no use after that
     */
    public static function issue(
        #[\SensitiveParameter] string $sessionToken,
        string $linkPath,
        \DateTimeImmutable $expiresAt,
        bool $secure,
    ): Cookie {
        return Cookie::create(self::NAME)
            ->withValue($sessionToken)
            ->withPath($linkPath)
            ->withExpires($expiresAt)
            ->withSecure($secure)
            ->withHttpOnly(true)
            ->withSameSite(Cookie::SAMESITE_LAX);
    }
}
