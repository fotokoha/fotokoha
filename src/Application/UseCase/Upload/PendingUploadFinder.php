<?php

declare(strict_types=1);

namespace Fotokoha\Application\UseCase\Upload;

use Fotokoha\Application\Exception\NotFound;
use Fotokoha\Application\Port\PendingUploadRepository;
use Fotokoha\Application\Service\UploaderContext;
use Fotokoha\Application\Upload\PendingUpload;
use Fotokoha\Application\Upload\PendingUploadId;
use Fotokoha\Domain\Shared\InvalidValue;

final readonly class PendingUploadFinder
{
    public function __construct(private PendingUploadRepository $pendingUploads)
    {
    }

    /**
     * @throws NotFound when there is no such upload in this session
     */
    public function ownedBy(UploaderContext $context, string $uploadId): PendingUpload
    {
        try {
            $id = PendingUploadId::fromString($uploadId);
        } catch (InvalidValue) {
            throw NotFound::upload();
        }

        $upload = $this->pendingUploads->ofId($id);

        if (null === $upload || !$upload->belongsTo($context->session->id())) {
            throw NotFound::upload();
        }

        return $upload;
    }
}
