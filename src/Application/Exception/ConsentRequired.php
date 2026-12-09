<?php

declare(strict_types=1);

namespace Fotokoha\Application\Exception;

final class ConsentRequired extends ApplicationError
{
    public function __construct()
    {
        parent::__construct('The rights declaration must be accepted before uploading.');
    }
}
