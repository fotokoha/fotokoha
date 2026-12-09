<?php

declare(strict_types=1);

namespace Fotokoha\Domain\Admin;

use Fotokoha\Domain\Shared\InvalidValue;

final readonly class EmailAddress
{
    private const MAX_LENGTH = 254;

    private function __construct(public string $value)
    {
    }

    public static function fromString(string $value): self
    {
        $normalized = strtolower(trim($value));

        if (\strlen($normalized) > self::MAX_LENGTH || false === filter_var($normalized, \FILTER_VALIDATE_EMAIL)) {
            throw new InvalidValue('Not a valid e-mail address.');
        }

        return new self($normalized);
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }
}
