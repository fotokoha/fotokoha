<?php

declare(strict_types=1);

namespace Fotokoha\Application\UseCase\Upload;

use Fotokoha\Application\Port\ChunkStore;
use Fotokoha\Application\Port\PendingUploadRepository;
use Fotokoha\Application\Service\UploaderAccess;

final readonly class CancelUploadHandler
{
    public function __construct(
        private UploaderAccess $access,
        private PendingUploadFinder $finder,
        private PendingUploadRepository $pendingUploads,
        private ChunkStore $chunks,
    ) {
    }

    public function __invoke(CancelUpload $command): void
    {
        // Cancelling stays possible after the link has expired.
        $context = $this->access->authenticate($command->sessionToken);
        $upload = $this->finder->ownedBy($context, $command->uploadId);

        $this->chunks->discard($upload->id());
        $this->pendingUploads->remove($upload);
    }
}
