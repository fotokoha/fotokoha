<?php

declare(strict_types=1);

namespace Fotokoha\Application\UseCase\Admin;

final readonly class RegisterAdmin
{
    public function __construct(
        public string $email,
        #[\SensitiveParameter] public string $plainPassword,
        public bool $receivesDigest = true,
    ) {
    }
}
