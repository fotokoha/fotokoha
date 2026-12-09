<?php

declare(strict_types=1);

namespace Fotokoha\Application\Port;

interface IdGenerator
{
    /**
     * @return string a lowercase UUID
     */
    public function next(): string;
}
