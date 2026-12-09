<?php

declare(strict_types=1);

namespace Fotokoha\Application\UseCase\Upload;

use Fotokoha\Domain\Shared\ByteSize;
use Fotokoha\Domain\Upload\UploadedFile;

final readonly class UploadProgress
{
    /**
     * @param UploadedFile|null $completedFile set once the last chunk has arrived and the file is stored
     */
    public function __construct(
        public ByteSize $offset,
        public ByteSize $announcedSize,
        public ?UploadedFile $completedFile = null,
    ) {
    }
}
