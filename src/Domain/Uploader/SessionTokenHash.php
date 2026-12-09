<?php

declare(strict_types=1);

namespace Fotokoha\Domain\Uploader;

use Fotokoha\Domain\Shared\InvalidValue;

/**
 * SHA-256 of the session token from the browser cookie. Only this hash is
 * stored, so a database leak does not reveal usable sessions. The token is
 * random with 256 bits, which makes a fast hash sufficient.
 */
final readonly class SessionTokenHash
{
    private const MIN_TOKEN_LENGTH = 43;
    private const PATTERN = '/^[0-9a-f]{64}\z/';

    private function __construct(public string $value)
    {
    }

    public static function fromToken(string $token): self
    {
        if (\strlen($token) < self::MIN_TOKEN_LENGTH) {
            throw new InvalidValue('A session token must carry at least 256 bits.');
        }

        return new self(hash('sha256', $token));
    }

    public static function fromHash(string $hash): self
    {
        if (1 !== preg_match(self::PATTERN, $hash)) {
            throw new InvalidValue('A session token hash must be 64 lowercase hex digits.');
        }

        return new self($hash);
    }

    public function matches(string $token): bool
    {
        return hash_equals($this->value, hash('sha256', $token));
    }
}
