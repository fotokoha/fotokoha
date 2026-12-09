<?php

declare(strict_types=1);

namespace Fotokoha\Application\Exception;

final class StorageFull extends ApplicationError
{
    public function __construct()
    {
        parent::__construct('The server does not have enough free space for this upload.');
    }
}
