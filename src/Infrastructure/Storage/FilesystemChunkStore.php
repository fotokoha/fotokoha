<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Storage;

use Fotokoha\Application\Port\ChunkStore;
use Fotokoha\Application\Port\CompletedChunks;
use Fotokoha\Application\Upload\PendingUploadId;
use Fotokoha\Domain\Shared\ByteSize;
use Fotokoha\Domain\Upload\FileHash;

/**
 * Keeps each unfinished upload as one growing file plus a small state file.
 *
 * The state holds the number of bytes that count and the SHA-256 context
 * after exactly those bytes. A request that dies in the middle of a chunk
 * leaves surplus bytes in the data file; the next append cuts them off, so
 * data and hash can never drift apart.
 */
final readonly class FilesystemChunkStore implements ChunkStore
{
    private const BLOCK = 262144;
    private const DENY_ALL = "Require all denied\nDeny from all\n";

    public function __construct(private string $chunkDir)
    {
    }

    public function create(PendingUploadId $id): void
    {
        $this->ensureDirectory();

        if (false === @file_put_contents($this->dataPath($id), '')) {
            throw new \RuntimeException('Could not create the file for an upload.');
        }

        $this->writeState($id, 0, hash_init('sha256'));
    }

    public function append(PendingUploadId $id, $data, int $maxBytes): int
    {
        [$bytes, $hash] = $this->readState($id);

        $file = @fopen($this->dataPath($id), 'c+');

        if (false === $file) {
            throw new \RuntimeException('Could not open the file of an upload.');
        }

        try {
            if (!ftruncate($file, $bytes) || 0 !== fseek($file, $bytes)) {
                throw new \RuntimeException('Could not position the file of an upload.');
            }

            $appended = 0;
            $limit = $maxBytes + 1;

            while ($appended < $limit && !feof($data)) {
                $block = fread($data, max(1, min(self::BLOCK, $limit - $appended)));

                if (false === $block) {
                    throw new \RuntimeException('Could not read the chunk.');
                }

                if ('' === $block) {
                    continue;
                }

                if (\strlen($block) !== fwrite($file, $block)) {
                    throw new \RuntimeException('Could not write the chunk. Is the disk full?');
                }

                hash_update($hash, $block);
                $appended += \strlen($block);
            }

            if (!fflush($file)) {
                throw new \RuntimeException('Could not write the chunk. Is the disk full?');
            }
        } finally {
            fclose($file);
        }

        $this->writeState($id, $bytes + $appended, $hash);

        return $appended;
    }

    public function complete(PendingUploadId $id): CompletedChunks
    {
        [$bytes, $hash] = $this->readState($id);

        return new CompletedChunks(
            $this->dataPath($id),
            ByteSize::fromBytes($bytes),
            FileHash::fromHex(hash_final($hash)),
        );
    }

    public function discard(PendingUploadId $id): void
    {
        foreach ([$this->dataPath($id), $this->statePath($id)] as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }

    /**
     * @return array{int<0, max>, \HashContext}
     */
    private function readState(PendingUploadId $id): array
    {
        $serialized = @file_get_contents($this->statePath($id));

        if (false === $serialized) {
            throw new \RuntimeException('The upload is not known to the chunk store.');
        }

        $state = unserialize($serialized, ['allowed_classes' => [\HashContext::class]]);

        if (!\is_array($state) || !\is_int($state[0] ?? null) || $state[0] < 0 || !($state[1] ?? null) instanceof \HashContext) {
            throw new \RuntimeException('The state of an upload is damaged.');
        }

        return [$state[0], $state[1]];
    }

    /**
     * Written to a temporary file and renamed, so a crash never leaves
     * half a state behind.
     */
    private function writeState(PendingUploadId $id, int $bytes, \HashContext $hash): void
    {
        $path = $this->statePath($id);
        $temporary = $path.'.tmp';

        if (false === @file_put_contents($temporary, serialize([$bytes, $hash])) || !@rename($temporary, $path)) {
            throw new \RuntimeException('Could not save the state of an upload.');
        }
    }

    private function dataPath(PendingUploadId $id): string
    {
        return $this->chunkDir.'/'.$id->value.'.part';
    }

    private function statePath(PendingUploadId $id): string
    {
        return $this->chunkDir.'/'.$id->value.'.state';
    }

    private function ensureDirectory(): void
    {
        if (!is_dir($this->chunkDir) && !@mkdir($this->chunkDir, 0755, true) && !is_dir($this->chunkDir)) {
            throw new \RuntimeException('Could not create the folder for unfinished uploads.');
        }

        $htaccess = $this->chunkDir.'/.htaccess';

        if (!is_file($htaccess)) {
            @file_put_contents($htaccess, self::DENY_ALL);
        }
    }
}
