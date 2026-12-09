<?php

declare(strict_types=1);

namespace Fotokoha\Application\UseCase\Uploader;

final readonly class ListOwnFiles
{
    public function __construct(#[\SensitiveParameter] public string $sessionToken)
    {
    }
}
