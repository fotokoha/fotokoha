<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Persistence\Type;

use Fotokoha\Domain\Uploader\DisplayName;

/**
 * @extends StringValueObjectType<DisplayName>
 */
final class DisplayNameType extends StringValueObjectType
{
    protected function fromString(string $value): DisplayName
    {
        return DisplayName::fromString($value);
    }

    protected function toString(object $value): string
    {
        return $value->value;
    }

    protected function valueObjectClass(): string
    {
        return DisplayName::class;
    }

    protected function length(): int
    {
        return 80;
    }
}
