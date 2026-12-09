<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Persistence\Type;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Type;
use Fotokoha\Domain\Shared\ByteSize;

final class ByteSizeType extends Type
{
    public function getSQLDeclaration(array $column, AbstractPlatform $platform): string
    {
        return $platform->getBigIntTypeDeclarationSQL($column);
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?ByteSize
    {
        if (null === $value) {
            return null;
        }

        if (!is_numeric($value)) {
            throw new \UnexpectedValueException('Expected a number of bytes from the database.');
        }

        return ByteSize::fromBytes((int) $value);
    }

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?int
    {
        if (null === $value) {
            return null;
        }

        if (!$value instanceof ByteSize) {
            throw new \UnexpectedValueException(\sprintf('Expected %s, got %s.', ByteSize::class, get_debug_type($value)));
        }

        return $value->bytes;
    }
}
