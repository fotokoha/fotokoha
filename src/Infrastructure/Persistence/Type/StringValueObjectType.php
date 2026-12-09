<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Persistence\Type;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Type;

/**
 * Maps a value object that wraps one string to a VARCHAR column, so domain
 * classes need no knowledge of the database.
 *
 * @template T of object
 */
abstract class StringValueObjectType extends Type
{
    /**
     * @return T
     */
    abstract protected function fromString(string $value): object;

    /**
     * @param T $value
     */
    abstract protected function toString(object $value): string;

    /**
     * @return class-string<T>
     */
    abstract protected function valueObjectClass(): string;

    abstract protected function length(): int;

    public function getSQLDeclaration(array $column, AbstractPlatform $platform): string
    {
        $column['length'] = $this->length();

        return $platform->getStringTypeDeclarationSQL($column);
    }

    /**
     * @return T|null
     */
    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?object
    {
        if (null === $value) {
            return null;
        }

        if (!\is_string($value)) {
            throw new \UnexpectedValueException(\sprintf('Expected a string from the database for %s.', $this->valueObjectClass()));
        }

        return $this->fromString($value);
    }

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (null === $value) {
            return null;
        }

        $class = $this->valueObjectClass();

        if (!$value instanceof $class) {
            throw new \UnexpectedValueException(\sprintf('Expected %s, got %s.', $class, get_debug_type($value)));
        }

        return $this->toString($value);
    }
}
