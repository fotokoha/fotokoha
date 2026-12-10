<?php

declare(strict_types=1);

namespace Fotokoha\Application\UseCase\Uploader;

use Fotokoha\Application\Exception\NotFound;
use Fotokoha\Application\Port\Clock;
use Fotokoha\Application\Port\FileStorage;
use Fotokoha\Application\Port\ManifestWriter;
use Fotokoha\Application\Port\Mutex;
use Fotokoha\Application\Port\ThumbnailGenerator;
use Fotokoha\Application\Port\UploadedFileRepository;
use Fotokoha\Application\Service\CollectionDetector;
use Fotokoha\Application\Service\UploaderAccess;
use Fotokoha\Domain\Shared\InvalidValue;
use Fotokoha\Domain\Upload\UploadedFileId;

final readonly class DeleteOwnFileHandler
{
    public function __construct(
        private UploaderAccess $access,
        private UploadedFileRepository $files,
        private CollectionDetector $collectionDetector,
        private FileStorage $storage,
        private ThumbnailGenerator $thumbnails,
        private ManifestWriter $manifest,
        private Clock $clock,
        private Mutex $mutex,
    ) {
    }

    public function __invoke(DeleteOwnFile $command): void
    {
        $context = $this->access->authenticateWhileOpen($command->sessionToken);

        try {
            $fileId = UploadedFileId::fromString($command->fileId);
        } catch (InvalidValue) {
            throw NotFound::file();
        }

        // Not while an upload of the same event rewrites the manifest.
        $this->mutex->synchronized('event-'.$context->event->id()->value, function () use ($context, $fileId): void {
            $remaining = [];
            $target = null;

            foreach ($this->collectionDetector->stillStored($context, $this->files->ofSession($context->session->id())) as $file) {
                if ($file->id()->equals($fileId)) {
                    $target = $file;
                } else {
                    $remaining[] = $file;
                }
            }

            if (null === $target) {
                throw NotFound::file();
            }

            $this->storage->delete($context->locationOf($target->storedName()));
            $this->thumbnails->remove($target->id());
            $target->deleteByUploader($this->clock->now());
            $this->files->save($target);
            $this->manifest->write($context->event, $context->session, $remaining);
        });
    }
}
