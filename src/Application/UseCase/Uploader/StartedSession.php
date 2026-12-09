<?php

declare(strict_types=1);

namespace Fotokoha\Application\UseCase\Uploader;

use Fotokoha\Domain\Uploader\UploaderSession;

final readonly class StartedSession
{
    /**
     * @param string $sessionToken goes into the browser cookie; it is not stored anywhere else
     */
    public function __construct(
        public UploaderSession $session,
        #[\SensitiveParameter] public string $sessionToken,
    ) {
    }
}
