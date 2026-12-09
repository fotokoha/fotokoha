<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Double;

use Fotokoha\Application\Port\ThumbnailGenerator;
use Fotokoha\Domain\Upload\MediaType;
use Fotokoha\Domain\Upload\UploadedFileId;

final class InMemoryThumbnailGenerator implements ThumbnailGenerator
{
    /**
     * @var array<string, string>
     */
    private array $thumbnails = [];

    public function generate(UploadedFileId $fileId, string $localPath, MediaType $type): void
    {
        if ($type->isImage()) {
            $this->thumbnails[$fileId->value] = 'thumbnail of '.$localPath;
        }
    }

    public function find(UploadedFileId $fileId): ?string
    {
        return $this->thumbnails[$fileId->value] ?? null;
    }

    public function remove(UploadedFileId $fileId): void
    {
        unset($this->thumbnails[$fileId->value]);
    }

    public function count(): int
    {
        return \count($this->thumbnails);
    }
}
