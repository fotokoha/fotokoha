<?php

declare(strict_types=1);

namespace Fotokoha\Application\UseCase\Upload;

final readonly class CancelUpload
{
    public function __construct(
        #[\SensitiveParameter] public string $sessionToken,
        public string $uploadId,
    ) {
    }
}
