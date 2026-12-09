<?php

declare(strict_types=1);

namespace Fotokoha\Application\UseCase\Upload;

final readonly class AppendChunk
{
    /**
     * @param int      $offset where the client believes the upload continues
     * @param resource $data   readable stream with the chunk
     */
    public function __construct(
        #[\SensitiveParameter] public string $sessionToken,
        public string $uploadId,
        public int $offset,
        public mixed $data,
    ) {
    }
}
