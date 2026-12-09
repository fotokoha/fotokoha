<?php

declare(strict_types=1);

namespace Fotokoha\Application\UseCase\Uploader;

use Fotokoha\Application\Port\UploadedFileRepository;
use Fotokoha\Application\Service\CollectionDetector;
use Fotokoha\Application\Service\UploaderAccess;
use Fotokoha\Domain\Upload\UploadedFile;

final readonly class ListOwnFilesHandler
{
    public function __construct(
        private UploaderAccess $access,
        private UploadedFileRepository $files,
        private CollectionDetector $collectionDetector,
    ) {
    }

    /**
     * @return list<UploadedFile> neither deleted nor collected files
     */
    public function __invoke(ListOwnFiles $query): array
    {
        $context = $this->access->authenticateWhileOpen($query->sessionToken);

        return $this->collectionDetector->stillStored(
            $context,
            $this->files->ofSession($context->session->id()),
        );
    }
}
