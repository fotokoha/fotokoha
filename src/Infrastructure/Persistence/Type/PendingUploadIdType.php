<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Persistence\Type;

use Fotokoha\Application\Upload\PendingUploadId;

/**
 * @extends StringValueObjectType<PendingUploadId>
 */
final class PendingUploadIdType extends StringValueObjectType
{
    protected function fromString(string $value): PendingUploadId
    {
        return PendingUploadId::fromString($value);
    }

    protected function toString(object $value): string
    {
        return $value->value;
    }

    protected function valueObjectClass(): string
    {
        return PendingUploadId::class;
    }

    protected function length(): int
    {
        return 36;
    }
}
