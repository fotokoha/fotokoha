<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\System;

use Fotokoha\Application\Port\IdGenerator;
use Symfony\Component\Uid\Uuid;

/**
 * Version 7 UUIDs start with a timestamp, so ids sort by creation time.
 */
final readonly class UuidV7Generator implements IdGenerator
{
    public function next(): string
    {
        return Uuid::v7()->toRfc4122();
    }
}
