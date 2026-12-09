<?php

declare(strict_types=1);

namespace Fotokoha\Application\Service;

use Fotokoha\Application\Port\Clock;
use Fotokoha\Application\Port\FileStorage;
use Fotokoha\Application\Port\ThumbnailGenerator;
use Fotokoha\Application\Port\UploadedFileRepository;
use Fotokoha\Domain\Upload\UploadedFile;

/**
 * The admin collects files by moving them away over FTP. A stored file that
 * is no longer in the target therefore counts as collected.
 */
final readonly class CollectionDetector
{
    public function __construct(
        private FileStorage $storage,
        private UploadedFileRepository $files,
        private ThumbnailGenerator $thumbnails,
        private Clock $clock,
    ) {
    }

    /**
     * @param list<UploadedFile> $files files of the context's session
     *
     * @return list<UploadedFile> the files that still lie in the target
     */
    public function stillStored(UploaderContext $context, array $files): array
    {
        $stillStored = [];

        foreach ($files as $file) {
            if (!$file->occupiesStorage()) {
                continue;
            }

            if ($this->storage->exists($context->locationOf($file->storedName()))) {
                $stillStored[] = $file;

                continue;
            }

            $file->markCollected($this->clock->now());
            $this->files->save($file);
            $this->thumbnails->remove($file->id());
        }

        return $stillStored;
    }
}
