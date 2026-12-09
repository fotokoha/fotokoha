<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Persistence\Type;

use Fotokoha\Domain\Uploader\SessionTokenHash;

/**
 * @extends StringValueObjectType<SessionTokenHash>
 */
final class SessionTokenHashType extends StringValueObjectType
{
    protected function fromString(string $value): SessionTokenHash
    {
        return SessionTokenHash::fromHash($value);
    }

    protected function toString(object $value): string
    {
        return $value->value;
    }

    protected function valueObjectClass(): string
    {
        return SessionTokenHash::class;
    }

    protected function length(): int
    {
        return 64;
    }
}
