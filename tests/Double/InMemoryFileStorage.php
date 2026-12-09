<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Double;

use Fotokoha\Application\Port\FileStorage;
use Fotokoha\Application\Port\StorageLocation;
use Fotokoha\Domain\Shared\ByteSize;

final class InMemoryFileStorage implements FileStorage
{
    /**
     * @var array<string, string> storage path => local path the file came from
     */
    private array $files = [];

    private ?ByteSize $freeSpace = null;

    public function moveIn(string $localPath, StorageLocation $location): void
    {
        $this->files[$location->path()] = $localPath;
    }

    public function exists(StorageLocation $location): bool
    {
        return isset($this->files[$location->path()]);
    }

    public function delete(StorageLocation $location): void
    {
        unset($this->files[$location->path()]);
    }

    public function freeSpace(): ?ByteSize
    {
        return $this->freeSpace;
    }

    public function hasFreeSpace(ByteSize $freeSpace): void
    {
        $this->freeSpace = $freeSpace;
    }

    /**
     * What the admin does over FTP: take a file out of the target.
     */
    public function collect(string $path): void
    {
        if (!isset($this->files[$path])) {
            throw new \LogicException(\sprintf('There is no file "%s" to collect.', $path));
        }

        unset($this->files[$path]);
    }

    /**
     * @return list<string>
     */
    public function paths(): array
    {
        return array_keys($this->files);
    }
}
