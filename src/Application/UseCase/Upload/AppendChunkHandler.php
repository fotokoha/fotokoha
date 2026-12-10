<?php

declare(strict_types=1);

namespace Fotokoha\Application\UseCase\Upload;

use Fotokoha\Application\Exception\Conflict;
use Fotokoha\Application\Port\ChunkStore;
use Fotokoha\Application\Port\Mutex;
use Fotokoha\Application\Port\PendingUploadRepository;
use Fotokoha\Application\Service\UploadCompleter;
use Fotokoha\Application\Service\UploaderAccess;
use Fotokoha\Domain\Shared\ByteSize;
use Fotokoha\Domain\Upload\UploadedFile;

final readonly class AppendChunkHandler
{
    public function __construct(
        private UploaderAccess $access,
        private PendingUploadFinder $finder,
        private PendingUploadRepository $pendingUploads,
        private ChunkStore $chunks,
        private UploadCompleter $completer,
        private Mutex $mutex,
    ) {
    }

    public function __invoke(AppendChunk $command): UploadProgress
    {
        if (!\is_resource($command->data)) {
            throw new \InvalidArgumentException('The chunk must be a readable stream.');
        }

        $context = $this->access->authenticateWhileOpen($command->sessionToken);
        $upload = $this->finder->ownedBy($context, $command->uploadId);

        if ($command->offset !== $upload->offset()->bytes) {
            throw Conflict::offsetMismatch($upload->offset()->bytes);
        }

        $remaining = $upload->remaining()->bytes;
        $appended = $this->chunks->append($upload->id(), $command->data, $remaining);

        if ($appended > $remaining) {
            $this->chunks->discard($upload->id());
            $this->pendingUploads->remove($upload);

            throw Conflict::sizeMismatch();
        }

        $upload->advanceBy(ByteSize::fromBytes($appended));

        if (!$upload->isComplete()) {
            $this->pendingUploads->save($upload);

            return new UploadProgress($upload->offset(), $upload->announcedSize());
        }

        // Completion picks a free file name and rewrites the folder's
        // manifest; two files finishing together must not do that at once.
        $file = $this->mutex->synchronized(
            'event-'.$context->event->id()->value,
            fn (): UploadedFile => $this->completer->complete($context, $upload),
        );

        return new UploadProgress($upload->offset(), $upload->announcedSize(), $file);
    }
}
