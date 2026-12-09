<?php

declare(strict_types=1);

namespace Fotokoha\Domain\Shared;

/**
 * A well-formed request that the business rules do not allow in the current state.
 */
abstract class RuleViolation extends \DomainException
{
}
