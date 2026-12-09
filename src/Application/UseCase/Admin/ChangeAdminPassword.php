<?php

declare(strict_types=1);

namespace Fotokoha\Application\UseCase\Admin;

final readonly class ChangeAdminPassword
{
    public function __construct(
        public string $adminId,
        #[\SensitiveParameter] public string $plainPassword,
    ) {
    }
}
