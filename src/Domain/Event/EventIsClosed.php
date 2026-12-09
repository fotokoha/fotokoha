<?php

declare(strict_types=1);

namespace Fotokoha\Domain\Event;

use Fotokoha\Domain\Shared\RuleViolation;

final class EventIsClosed extends RuleViolation
{
    public static function cannotBeChanged(): self
    {
        return new self('A closed event cannot be changed.');
    }
}
