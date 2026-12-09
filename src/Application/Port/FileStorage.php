<?php

declare(strict_types=1);

namespace Fotokoha\Application\Port;

use Fotokoha\Domain\Shared\ByteSize;

/**
 * The storage target the admin collects files from.
 */
interface FileStorage
{
    /**
     * Moves a completed upload into the target without altering its bytes.
     *
     * @param string $localPath path of the assembled file as returned by the ChunkStore
     */
    public function moveIn(string $localPath, StorageLocation $location): void;

    public function exists(StorageLocation $location): bool;

    /**
     * Deleting a file that is already gone is not an error.
     */
    public function delete(StorageLocation $location): void;

    /**
     * @return ByteSize|null null when the target cannot tell
     */
    public function freeSpace(): ?ByteSize;
}
