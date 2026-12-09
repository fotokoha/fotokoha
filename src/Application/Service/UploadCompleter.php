<?php

declare(strict_types=1);

namespace Fotokoha\Application\Service;

use Fotokoha\Application\Exception\Conflict;
use Fotokoha\Application\Exception\FileRejected;
use Fotokoha\Application\Port\ChunkStore;
use Fotokoha\Application\Port\Clock;
use Fotokoha\Application\Port\FileInspector;
use Fotokoha\Application\Port\FileStorage;
use Fotokoha\Application\Port\IdGenerator;
use Fotokoha\Application\Port\ManifestWriter;
use Fotokoha\Application\Port\PendingUploadRepository;
use Fotokoha\Application\Port\ThumbnailGenerator;
use Fotokoha\Application\Port\UploadedFileRepository;
use Fotokoha\Application\Upload\PendingUpload;
use Fotokoha\Domain\Upload\MediaType;
use Fotokoha\Domain\Upload\StoredFileName;
use Fotokoha\Domain\Upload\UploadedFile;
use Fotokoha\Domain\Upload\UploadedFileId;

/**
 * Turns a fully received upload into a stored file: verify, name, move
 * into the target, record, and refresh the folder's manifest.
 */
final readonly class UploadCompleter
{
    public function __construct(
        private ChunkStore $chunks,
        private PendingUploadRepository $pendingUploads,
        private FileInspector $inspector,
        private FileStorage $storage,
        private UploadedFileRepository $files,
        private ThumbnailGenerator $thumbnails,
        private ManifestWriter $manifest,
        private CollectionDetector $collectionDetector,
        private IdGenerator $ids,
        private Clock $clock,
    ) {
    }

    /**
     * @throws Conflict     when the received size differs from the announced one
     * @throws FileRejected when the content is not an accepted image or video
     */
    public function complete(UploaderContext $context, PendingUpload $upload): UploadedFile
    {
        $completed = $this->chunks->complete($upload->id());

        if (!$completed->size->equals($upload->announcedSize())) {
            $this->abandon($upload);

            throw Conflict::sizeMismatch();
        }

        $mediaType = $this->inspector->inspect($completed->localPath);

        if (null === $mediaType) {
            $this->abandon($upload);

            throw FileRejected::notAnAcceptedMediaFile();
        }

        $siblings = $this->collectionDetector->stillStored(
            $context,
            $this->files->ofSession($context->session->id()),
        );

        $file = UploadedFile::record(
            UploadedFileId::fromString($this->ids->next()),
            $context->session->id(),
            $upload->originalName(),
            $this->freeNameFor($context, $upload, $mediaType, $siblings),
            $completed->size,
            $mediaType,
            $completed->hash,
            $this->clock->now(),
        );

        $this->thumbnails->generate($file->id(), $completed->localPath, $mediaType);
        $this->storage->moveIn($completed->localPath, $context->locationOf($file->storedName()));
        $this->files->save($file);
        $this->abandon($upload);
        $this->manifest->write($context->event, $context->session, [...$siblings, $file]);

        return $file;
    }

    private function abandon(PendingUpload $upload): void
    {
        $this->chunks->discard($upload->id());
        $this->pendingUploads->remove($upload);
    }

    /**
     * @param list<UploadedFile> $siblings
     */
    private function freeNameFor(
        UploaderContext $context,
        PendingUpload $upload,
        MediaType $mediaType,
        array $siblings,
    ): StoredFileName {
        $wanted = StoredFileName::fromOriginal($upload->originalName(), $mediaType);
        $candidate = $wanted;
        $number = 1;

        while ($this->isTaken($context, $candidate, $siblings)) {
            $candidate = $wanted->numbered(++$number);
        }

        return $candidate;
    }

    /**
     * @param list<UploadedFile> $siblings
     */
    private function isTaken(UploaderContext $context, StoredFileName $candidate, array $siblings): bool
    {
        foreach ($siblings as $sibling) {
            if ($sibling->storedName()->equals($candidate)) {
                return true;
            }
        }

        return $this->storage->exists($context->locationOf($candidate));
    }
}
