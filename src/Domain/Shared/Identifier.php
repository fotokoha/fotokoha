<?php

declare(strict_types=1);

namespace Fotokoha\Domain\Shared;

/**
 * Identity of an aggregate as a lowercase UUID string. Generated outside the domain.
 */
abstract readonly class Identifier implements \Stringable
{
    private const UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/';

    final private function __construct(public string $value)
    {
    }

    public static function fromString(string $value): static
    {
        if (1 !== preg_match(self::UUID, $value)) {
            throw new InvalidValue('An identifier must be a lowercase UUID.');
        }

        return new static($value);
    }

    public function __toString(): string
    {
        return $this->value;
    }

    public function equals(self $other): bool
    {
        return static::class === $other::class && $this->value === $other->value;
    }
}
