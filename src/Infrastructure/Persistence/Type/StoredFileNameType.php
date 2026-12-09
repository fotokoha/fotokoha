<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Persistence\Type;

use Fotokoha\Domain\Upload\StoredFileName;

/**
 * @extends StringValueObjectType<StoredFileName>
 */
final class StoredFileNameType extends StringValueObjectType
{
    protected function fromString(string $value): StoredFileName
    {
        return StoredFileName::fromString($value);
    }

    protected function toString(object $value): string
    {
        return $value->value();
    }

    protected function valueObjectClass(): string
    {
        return StoredFileName::class;
    }

    protected function length(): int
    {
        return 128;
    }
}
