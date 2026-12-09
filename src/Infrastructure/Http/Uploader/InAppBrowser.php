<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Http\Uploader;

/**
 * Messengers and social apps open links in a built-in browser that may
 * forget its cookies when it is closed, and with them the uploader session.
 */
final class InAppBrowser
{
    private const SIGNATURES = '/WhatsApp|FBAN|FBAV|FB_IAB|Instagram|Line\/|Snapchat|; wv\)/';

    public static function isLikely(?string $userAgent): bool
    {
        return null !== $userAgent && 1 === preg_match(self::SIGNATURES, $userAgent);
    }
}
