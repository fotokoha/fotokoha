<?php

declare(strict_types=1);

namespace Fotokoha\Domain\Upload;

use Fotokoha\Domain\Shared\InvalidValue;

/**
 * SHA-256 of the stored original. Lets the club prove which file was handed
 * over under which declaration.
 */
final readonly class FileHash
{
    private const PATTERN = '/^[0-9a-f]{64}\z/';

    private function __construct(public string $value)
    {
    }

    public static function fromHex(string $value): self
    {
        if (1 !== preg_match(self::PATTERN, $value)) {
            throw new InvalidValue('A file hash must be 64 lowercase hex digits.');
        }

        return new self($value);
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }
}
