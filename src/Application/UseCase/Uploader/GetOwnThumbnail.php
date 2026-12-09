<?php

declare(strict_types=1);

namespace Fotokoha\Application\UseCase\Uploader;

final readonly class GetOwnThumbnail
{
    public function __construct(
        #[\SensitiveParameter] public string $sessionToken,
        public string $fileId,
    ) {
    }
}
