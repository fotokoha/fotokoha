<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Persistence\Type;

use Fotokoha\Domain\Event\EventId;

/**
 * @extends StringValueObjectType<EventId>
 */
final class EventIdType extends StringValueObjectType
{
    protected function fromString(string $value): EventId
    {
        return EventId::fromString($value);
    }

    protected function toString(object $value): string
    {
        return $value->value;
    }

    protected function valueObjectClass(): string
    {
        return EventId::class;
    }

    protected function length(): int
    {
        return 36;
    }
}
