<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Double;

use Fotokoha\Application\Port\IdGenerator;

final class SequentialIdGenerator implements IdGenerator
{
    private int $counter = 0;

    public function next(): string
    {
        return \sprintf('00000000-0000-4000-8000-%012x', ++$this->counter);
    }
}
