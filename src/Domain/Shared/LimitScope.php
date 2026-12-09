<?php

declare(strict_types=1);

namespace Fotokoha\Domain\Shared;

enum LimitScope: string
{
    case File = 'file';
    case Session = 'session';
    case Event = 'event';
}
