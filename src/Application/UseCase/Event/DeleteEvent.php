<?php

declare(strict_types=1);

namespace Fotokoha\Application\UseCase\Event;

final readonly class DeleteEvent
{
    public function __construct(public string $eventId)
    {
    }
}
