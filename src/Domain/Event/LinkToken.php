<?php

declare(strict_types=1);

namespace Fotokoha\Domain\Event;

use Fotokoha\Domain\Shared\InvalidValue;

/**
 * The secret part of an upload link. 22 URL-safe base64 characters carry the
 * required 128 bits of randomness.
 */
final readonly class LinkToken
{
    private const PATTERN = '/^[A-Za-z0-9_-]{22,64}\z/';

    private function __construct(public string $value)
    {
    }

    public static function fromString(string $value): self
    {
        if (1 !== preg_match(self::PATTERN, $value)) {
            throw new InvalidValue('A link token must be 22 to 64 URL-safe base64 characters.');
        }

        return new self($value);
    }

    public function equals(self $other): bool
    {
        return hash_equals($this->value, $other->value);
    }
}
