<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\System;

use Fotokoha\Application\Port\TokenGenerator;
use Fotokoha\Domain\Event\LinkToken;

final readonly class RandomTokenGenerator implements TokenGenerator
{
    private const LINK_TOKEN_BYTES = 16;
    private const SESSION_TOKEN_BYTES = 32;

    public function linkToken(): LinkToken
    {
        return LinkToken::fromString(self::urlSafe(random_bytes(self::LINK_TOKEN_BYTES)));
    }

    public function sessionToken(): string
    {
        return self::urlSafe(random_bytes(self::SESSION_TOKEN_BYTES));
    }

    public function shortId(): string
    {
        return bin2hex(random_bytes(2));
    }

    private static function urlSafe(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
