<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Persistence\Type;

use Fotokoha\Domain\Shared\FolderName;

/**
 * @extends StringValueObjectType<FolderName>
 */
final class FolderNameType extends StringValueObjectType
{
    protected function fromString(string $value): FolderName
    {
        return FolderName::fromString($value);
    }

    protected function toString(object $value): string
    {
        return $value->value;
    }

    protected function valueObjectClass(): string
    {
        return FolderName::class;
    }

    protected function length(): int
    {
        return 100;
    }
}
