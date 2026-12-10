<?php

declare(strict_types=1);

namespace Fotokoha\Application\Service;

use Fotokoha\Application\Exception\Conflict;
use Fotokoha\Application\Port\ChunkStore;
use Fotokoha\Application\Port\PendingUploadRepository;
use Fotokoha\Application\Port\ThumbnailGenerator;
use Fotokoha\Application\Port\UploadedFileRepository;
use Fotokoha\Application\Port\UploaderSessionRepository;

/**
 * Forgets an uploader: the session with name and consent, the list of
 * files, previews and unfinished uploads.
 *
 * It never touches the storage target. As long as one of the uploader's
 * files still lies there, the record that says whose it is and under
 * which declaration it was handed over must stay; the admin collects or
 * deletes the files first.
 *
 * The caller holds the lock of the event.
 */
final readonly class UploaderRecordEraser
{
    public function __construct(
        private UploaderSessionRepository $sessions,
        private UploadedFileRepository $files,
        private PendingUploadRepository $pendingUploads,
        private ChunkStore $chunks,
        private ThumbnailGenerator $thumbnails,
        private CollectionDetector $collectionDetector,
    ) {
    }

    public function erase(UploaderContext $context): void
    {
        $session = $context->session;
        $files = $this->files->ofSession($session->id());

        if ([] !== $this->collectionDetector->stillStored($context, $files)) {
            throw Conflict::filesWaiting();
        }

        foreach ($this->pendingUploads->all() as $upload) {
            if ($upload->belongsTo($session->id())) {
                $this->chunks->discard($upload->id());
                $this->pendingUploads->remove($upload);
            }
        }

        foreach ($files as $file) {
            $this->thumbnails->remove($file->id());
        }

        $this->files->removeOfSession($session->id());
        $this->sessions->remove($session);
    }
}
