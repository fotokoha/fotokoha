<?php

declare(strict_types=1);

namespace Fotokoha\Application\Port;

use Fotokoha\Application\Upload\PendingUploadId;

/**
 * Temporary home of uploads that arrive in pieces. The implementation
 * updates the SHA-256 with every chunk, so a finished multi-gigabyte file
 * never has to be read again to hash it.
 */
interface ChunkStore
{
    public function create(PendingUploadId $id): void;

    /**
     * Appends at most $maxBytes + 1 bytes from the stream. A result greater
     * than $maxBytes tells the caller that the client sent too much.
     *
     * @param resource $data
     *
     * @return int number of bytes appended
     */
    public function append(PendingUploadId $id, $data, int $maxBytes): int;

    public function complete(PendingUploadId $id): CompletedChunks;

    /**
     * Removes everything kept for this upload. Unknown ids are ignored.
     */
    public function discard(PendingUploadId $id): void;
}
