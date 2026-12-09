<?php

declare(strict_types=1);

namespace Fotokoha\Application\Exception;

final class WeakPassword extends ApplicationError
{
    public const MIN_LENGTH = 12;

    public function __construct()
    {
        parent::__construct(\sprintf('A password needs at least %d characters.', self::MIN_LENGTH));
    }
}
