<?php

declare(strict_types=1);

namespace Fotokoha\Domain\Event;

use Fotokoha\Domain\Shared\RuleViolation;

final class UploadsNotAccepted extends RuleViolation
{
    public static function becauseClosed(): self
    {
        return new self('The event has been closed.');
    }

    public static function becauseExpired(): self
    {
        return new self('The upload link has expired.');
    }
}
