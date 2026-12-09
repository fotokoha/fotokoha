<?php

declare(strict_types=1);

namespace Fotokoha\Application\Port;

use Fotokoha\Domain\Shared\FolderName;
use Fotokoha\Domain\Upload\StoredFileName;

/**
 * Where a file lies in the storage target: event folder, uploader folder,
 * file name. Built from validated value objects only.
 */
final readonly class StorageLocation
{
    public function __construct(
        public FolderName $eventFolder,
        public FolderName $uploaderFolder,
        public StoredFileName $fileName,
    ) {
    }

    public function path(): string
    {
        return $this->eventFolder->value.'/'.$this->uploaderFolder->value.'/'.$this->fileName->value();
    }
}
