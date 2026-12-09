<?php

declare(strict_types=1);

namespace Fotokoha\Application\Port;

interface Clock
{
    public function now(): \DateTimeImmutable;
}
