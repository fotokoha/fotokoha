<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Http\Security;

use Fotokoha\Application\Port\PasswordHasher;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;

final readonly class SymfonyPasswordHasher implements PasswordHasher
{
    public function __construct(private PasswordHasherFactoryInterface $hasherFactory)
    {
    }

    public function hash(#[\SensitiveParameter] string $plainPassword): string
    {
        return $this->hasherFactory->getPasswordHasher(AdminIdentity::class)->hash($plainPassword);
    }
}
