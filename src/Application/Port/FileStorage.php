<?php

declare(strict_types=1);

namespace Fotokoha\Application\Port;

use Fotokoha\Domain\Shared\ByteSize;
use Fotokoha\Domain\Shared\FolderName;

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
     * Makes sure the place for an event's files exists, so the admin
     * finds it from the moment the event is created.
     *
     * @return bool false when the target cannot be written to
     */
    public function prepareEventFolder(FolderName $folder): bool;

    /**
     * @return ByteSize|null null when the target cannot tell
     */
    public function freeSpace(): ?ByteSize;
}
