<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Persistence\Type;

use Fotokoha\Domain\Uploader\UploaderSessionId;

/**
 * @extends StringValueObjectType<UploaderSessionId>
 */
final class UploaderSessionIdType extends StringValueObjectType
{
    protected function fromString(string $value): UploaderSessionId
    {
        return UploaderSessionId::fromString($value);
    }

    protected function toString(object $value): string
    {
        return $value->value;
    }

    protected function valueObjectClass(): string
    {
        return UploaderSessionId::class;
    }

    protected function length(): int
    {
        return 36;
    }
}
