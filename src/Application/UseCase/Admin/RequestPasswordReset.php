<?php

declare(strict_types=1);

namespace Fotokoha\Application\UseCase\Admin;

final readonly class RequestPasswordReset
{
    public function __construct(public string $email)
    {
    }
}
