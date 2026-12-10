<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Thumbnail;

use Fotokoha\Application\Port\ThumbnailGenerator;
use Fotokoha\Domain\Upload\MediaType;
use Fotokoha\Domain\Upload\UploadedFileId;

/**
 * Keeps one small JPEG per picture, named after the file's id. Imagick is
 * used when the host has it, GD otherwise. Videos get no preview in
 * version 1, and neither does HEIC without a capable Imagick.
 */
final readonly class StoredThumbnailGenerator implements ThumbnailGenerator
{
    private const MAX_EDGE = 480;
    private const QUALITY = 80;
    private const DENY_ALL = "Require all denied\nDeny from all\n";

    public function __construct(
        private string $thumbnailDir,
        private GdRenderer $gd,
        private ImagickRenderer $imagick,
    ) {
    }

    public function generate(UploadedFileId $fileId, string $localPath, MediaType $type): void
    {
        if (!$type->isImage()) {
            return;
        }

        try {
            $jpeg = $this->imagick->supports($type)
                ? $this->imagick->render($localPath, $type, self::MAX_EDGE, self::QUALITY)
                : null;
            $jpeg ??= $this->gd->render($localPath, $type, self::MAX_EDGE, self::QUALITY);

            if (null !== $jpeg) {
                $this->ensureDirectory();
                @file_put_contents($this->pathOf($fileId), $jpeg);
            }
        } catch (\Throwable) {
            // A missing preview must never cost the uploader the upload.
        }
    }

    public function find(UploadedFileId $fileId): ?string
    {
        $jpeg = @file_get_contents($this->pathOf($fileId));

        return false === $jpeg || '' === $jpeg ? null : $jpeg;
    }

    public function remove(UploadedFileId $fileId): void
    {
        if (is_file($this->pathOf($fileId))) {
            @unlink($this->pathOf($fileId));
        }
    }

    private function pathOf(UploadedFileId $fileId): string
    {
        return $this->thumbnailDir.'/'.$fileId->value.'.jpg';
    }

    private function ensureDirectory(): void
    {
        if (!is_dir($this->thumbnailDir)) {
            @mkdir($this->thumbnailDir, 0755, true);
        }

        if (!is_file($this->thumbnailDir.'/.htaccess')) {
            @file_put_contents($this->thumbnailDir.'/.htaccess', self::DENY_ALL);
        }
    }
}
