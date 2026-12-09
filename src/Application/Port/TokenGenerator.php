<?php

declare(strict_types=1);

namespace Fotokoha\Application\Port;

use Fotokoha\Domain\Event\LinkToken;

interface TokenGenerator
{
    /**
     * At least 128 bits of cryptographically secure randomness.
     */
    public function linkToken(): LinkToken;

    /**
     * At least 256 bits of cryptographically secure randomness, URL-safe.
     */
    public function sessionToken(): string;

    /**
     * Four lowercase hex digits that tell uploader folders apart.
     */
    public function shortId(): string;
}
