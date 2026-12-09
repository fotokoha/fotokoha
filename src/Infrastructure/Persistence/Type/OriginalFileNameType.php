<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Persistence\Type;

use Fotokoha\Domain\Upload\OriginalFileName;

/**
 * @extends StringValueObjectType<OriginalFileName>
 */
final class OriginalFileNameType extends StringValueObjectType
{
    protected function fromString(string $value): OriginalFileName
    {
        return OriginalFileName::fromString($value);
    }

    protected function toString(object $value): string
    {
        return $value->value;
    }

    protected function valueObjectClass(): string
    {
        return OriginalFileName::class;
    }

    protected function length(): int
    {
        return 255;
    }
}
