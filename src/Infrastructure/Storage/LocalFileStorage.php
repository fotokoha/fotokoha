<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Storage;

use Fotokoha\Application\Port\FileStorage;
use Fotokoha\Application\Port\StorageLocation;
use Fotokoha\Domain\Shared\ByteSize;
use Fotokoha\Domain\Shared\FolderName;

/**
 * Stores uploads in a folder on the webspace, where the admin collects
 * them by FTP.
 *
 * Files are moved with rename() instead of being copied through PHP: on
 * the same disk that is instant even for a 2 GB video, where a copy could
 * run into the time limit of shared hosting.
 */
final readonly class LocalFileStorage implements FileStorage
{
    private const DENY_ALL = "Require all denied\nDeny from all\n";

    public function __construct(private string $storageDir)
    {
    }

    public function moveIn(string $localPath, StorageLocation $location): void
    {
        $target = $this->pathOf($location);
        $this->ensureDirectory(\dirname($target));

        if (file_exists($target)) {
            throw new \RuntimeException(\sprintf('"%s" already exists in the storage target.', $location->path()));
        }

        if (!@rename($localPath, $target)) {
            // Different disks: fall back to copy and delete.
            if (!@copy($localPath, $target)) {
                throw new \RuntimeException(\sprintf('Could not move the upload to "%s".', $location->path()));
            }

            @unlink($localPath);
        }

        @chmod($target, 0644);
    }

    public function exists(StorageLocation $location): bool
    {
        clearstatcache(true, $this->pathOf($location));

        return is_file($this->pathOf($location));
    }

    public function delete(StorageLocation $location): void
    {
        $path = $this->pathOf($location);

        if (is_file($path) && !@unlink($path)) {
            throw new \RuntimeException(\sprintf('Could not delete "%s" from the storage target.', $location->path()));
        }
    }

    public function prepareEventFolder(FolderName $folder): bool
    {
        $directory = $this->storageDir.'/'.$folder->value;

        try {
            $this->ensureDirectory($directory);
        } catch (\RuntimeException) {
            return false;
        }

        return is_writable($directory);
    }

    public function freeSpace(): ?ByteSize
    {
        $this->ensureRoot();
        $free = @disk_free_space($this->storageDir);

        return false === $free ? null : ByteSize::fromBytes((int) $free);
    }

    private function pathOf(StorageLocation $location): string
    {
        return $this->storageDir.'/'.$location->path();
    }

    private function ensureDirectory(string $directory): void
    {
        $this->ensureRoot();

        if (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new \RuntimeException('Could not create a folder in the storage target.');
        }
    }

    /**
     * The target should lie outside the web root. Should it ever be
     * reachable, the .htaccess keeps Apache from serving or executing
     * anything in it.
     */
    private function ensureRoot(): void
    {
        if (!is_dir($this->storageDir) && !@mkdir($this->storageDir, 0755, true) && !is_dir($this->storageDir)) {
            throw new \RuntimeException('Could not create the storage target.');
        }

        $htaccess = $this->storageDir.'/.htaccess';

        if (!is_file($htaccess)) {
            @file_put_contents($htaccess, self::DENY_ALL);
        }
    }
}
