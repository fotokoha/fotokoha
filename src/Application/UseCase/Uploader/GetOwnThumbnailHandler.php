<?php

declare(strict_types=1);

namespace Fotokoha\Application\UseCase\Uploader;

use Fotokoha\Application\Exception\NotFound;
use Fotokoha\Application\Port\ThumbnailGenerator;
use Fotokoha\Application\Port\UploadedFileRepository;
use Fotokoha\Application\Service\UploaderAccess;
use Fotokoha\Domain\Shared\InvalidValue;
use Fotokoha\Domain\Upload\UploadedFileId;

final readonly class GetOwnThumbnailHandler
{
    public function __construct(
        private UploaderAccess $access,
        private UploadedFileRepository $files,
        private ThumbnailGenerator $thumbnails,
    ) {
    }

    /**
     * @return string|null JPEG bytes, or null when the file has no preview
     *
     * @throws NotFound when the file is not a visible file of this session
     */
    public function __invoke(GetOwnThumbnail $query): ?string
    {
        $context = $this->access->authenticateWhileOpen($query->sessionToken);

        try {
            $fileId = UploadedFileId::fromString($query->fileId);
        } catch (InvalidValue) {
            throw NotFound::file();
        }

        $file = $this->files->ofId($fileId);

        if (null === $file || !$file->sessionId()->equals($context->session->id()) || !$file->isVisibleToUploader()) {
            throw NotFound::file();
        }

        return $this->thumbnails->find($file->id());
    }
}
