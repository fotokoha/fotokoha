<?php

declare(strict_types=1);

namespace Fotokoha\Application\UseCase\Upload;

use Fotokoha\Application\Service\UploaderAccess;

/**
 * Lets an interrupted client ask where to continue.
 */
final readonly class GetUploadProgressHandler
{
    public function __construct(
        private UploaderAccess $access,
        private PendingUploadFinder $finder,
    ) {
    }

    public function __invoke(GetUploadProgress $query): UploadProgress
    {
        $context = $this->access->authenticateWhileOpen($query->sessionToken);
        $upload = $this->finder->ownedBy($context, $query->uploadId);

        return new UploadProgress($upload->offset(), $upload->announcedSize());
    }
}
