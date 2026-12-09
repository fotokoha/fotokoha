<?php

declare(strict_types=1);

namespace Fotokoha\Domain\Shared;

/**
 * A value does not have the shape its value object requires.
 */
final class InvalidValue extends \InvalidArgumentException
{
}
