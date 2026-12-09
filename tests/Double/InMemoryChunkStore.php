<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Double;

use Fotokoha\Application\Port\ChunkStore;
use Fotokoha\Application\Port\CompletedChunks;
use Fotokoha\Application\Upload\PendingUploadId;
use Fotokoha\Domain\Shared\ByteSize;
use Fotokoha\Domain\Upload\FileHash;

final class InMemoryChunkStore implements ChunkStore
{
    /**
     * @var array<string, string>
     */
    private array $buffers = [];

    public function create(PendingUploadId $id): void
    {
        $this->buffers[$id->value] = '';
    }

    public function append(PendingUploadId $id, $data, int $maxBytes): int
    {
        $chunk = (string) stream_get_contents($data, $maxBytes + 1);
        $this->buffers[$id->value] = $this->buffer($id).$chunk;

        return \strlen($chunk);
    }

    public function complete(PendingUploadId $id): CompletedChunks
    {
        $content = $this->buffer($id);

        return new CompletedChunks(
            'memory://'.$id->value,
            ByteSize::fromBytes(\strlen($content)),
            FileHash::fromHex(hash('sha256', $content)),
        );
    }

    public function discard(PendingUploadId $id): void
    {
        unset($this->buffers[$id->value]);
    }

    public function holds(PendingUploadId $id): bool
    {
        return isset($this->buffers[$id->value]);
    }

    public function isEmpty(): bool
    {
        return [] === $this->buffers;
    }

    private function buffer(PendingUploadId $id): string
    {
        return $this->buffers[$id->value] ?? throw new \LogicException('Unknown upload.');
    }
}
