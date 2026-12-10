<?php

declare(strict_types=1);

namespace Fotokoha\Application\UseCase\Admin;

final readonly class ResetPassword
{
    public function __construct(
        #[\SensitiveParameter] public string $token,
        #[\SensitiveParameter] public string $plainPassword,
    ) {
    }
}
