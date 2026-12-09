<?php

declare(strict_types=1);

namespace Fotokoha\Application\UseCase\Uploader;

final readonly class OpenUploadLink
{
    /**
     * @param string|null $sessionToken the token from the browser cookie, if any
     */
    public function __construct(
        public string $linkToken,
        #[\SensitiveParameter] public ?string $sessionToken = null,
    ) {
    }
}
