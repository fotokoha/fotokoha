<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Persistence\Type;

use Fotokoha\Domain\Upload\FileHash;

/**
 * @extends StringValueObjectType<FileHash>
 */
final class FileHashType extends StringValueObjectType
{
    protected function fromString(string $value): FileHash
    {
        return FileHash::fromHex($value);
    }

    protected function toString(object $value): string
    {
        return $value->value;
    }

    protected function valueObjectClass(): string
    {
        return FileHash::class;
    }

    protected function length(): int
    {
        return 64;
    }
}
