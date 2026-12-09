<?php

declare(strict_types=1);

namespace Fotokoha\Application\Port;

use Fotokoha\Domain\Shared\ByteSize;
use Fotokoha\Domain\Upload\FileHash;

final readonly class CompletedChunks
{
    /**
     * @param string $localPath where the assembled file can be read
     */
    public function __construct(
        public string $localPath,
        public ByteSize $size,
        public FileHash $hash,
    ) {
    }
}
