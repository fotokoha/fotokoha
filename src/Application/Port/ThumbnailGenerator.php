<?php

declare(strict_types=1);

namespace Fotokoha\Application\Port;

use Fotokoha\Domain\Upload\MediaType;
use Fotokoha\Domain\Upload\UploadedFileId;

/**
 * Creates and keeps re-encoded previews. Previews live outside the storage
 * target and are the only image data the application ever serves.
 */
interface ThumbnailGenerator
{
    /**
     * Must not fail the upload: when no preview can be made, none is kept.
     */
    public function generate(UploadedFileId $fileId, string $localPath, MediaType $type): void;

    /**
     * @return string|null JPEG bytes, or null when there is no preview
     */
    public function find(UploadedFileId $fileId): ?string;

    public function remove(UploadedFileId $fileId): void;
}
