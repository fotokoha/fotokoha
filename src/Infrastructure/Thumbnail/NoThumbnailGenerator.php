<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Thumbnail;

use Fotokoha\Application\Port\ThumbnailGenerator;
use Fotokoha\Domain\Upload\MediaType;
use Fotokoha\Domain\Upload\UploadedFileId;

/**
 * Stand-in until work package 7 adds the Imagick/GD generator: no file
 * gets a preview, which the application already handles for videos.
 */
final readonly class NoThumbnailGenerator implements ThumbnailGenerator
{
    public function generate(UploadedFileId $fileId, string $localPath, MediaType $type): void
    {
    }

    public function find(UploadedFileId $fileId): ?string
    {
        return null;
    }

    public function remove(UploadedFileId $fileId): void
    {
    }
}
