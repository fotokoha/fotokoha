<?php

declare(strict_types=1);

namespace Fotokoha\Domain\Event;

enum EventStatus: string
{
    case Open = 'open';
    case Closed = 'closed';
}
