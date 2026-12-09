<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Persistence\Type;

use Fotokoha\Domain\Upload\UploadedFileId;

/**
 * @extends StringValueObjectType<UploadedFileId>
 */
final class UploadedFileIdType extends StringValueObjectType
{
    protected function fromString(string $value): UploadedFileId
    {
        return UploadedFileId::fromString($value);
    }

    protected function toString(object $value): string
    {
        return $value->value;
    }

    protected function valueObjectClass(): string
    {
        return UploadedFileId::class;
    }

    protected function length(): int
    {
        return 36;
    }
}
