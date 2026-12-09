<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Persistence\Type;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Type;

/**
 * Stores moments in UTC. MySQL DATETIME columns carry no time zone, and
 * shared hosts differ in their PHP default zone, so the stock type would
 * shift times when a site moves to another server.
 */
final class UtcDateTimeImmutableType extends Type
{
    public function getSQLDeclaration(array $column, AbstractPlatform $platform): string
    {
        return $platform->getDateTimeTypeDeclarationSQL($column);
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?\DateTimeImmutable
    {
        if (null === $value) {
            return null;
        }

        if (!\is_string($value)) {
            throw new \UnexpectedValueException('Expected a date-time string from the database.');
        }

        $moment = \DateTimeImmutable::createFromFormat(
            '!'.$platform->getDateTimeFormatString(),
            $value,
            new \DateTimeZone('UTC'),
        );

        if (false === $moment) {
            throw new \UnexpectedValueException(\sprintf('"%s" is not a valid date-time.', $value));
        }

        return $moment;
    }

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (null === $value) {
            return null;
        }

        if (!$value instanceof \DateTimeImmutable) {
            throw new \UnexpectedValueException(\sprintf('Expected %s, got %s.', \DateTimeImmutable::class, get_debug_type($value)));
        }

        return $value->setTimezone(new \DateTimeZone('UTC'))->format($platform->getDateTimeFormatString());
    }
}
