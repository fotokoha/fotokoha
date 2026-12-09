<?php

declare(strict_types=1);

namespace Fotokoha\Application\Port;

use Fotokoha\Domain\Upload\MediaType;

interface FileInspector
{
    /**
     * Decides from the content, never from the name, whether the file is a
     * genuine and allowed image or video.
     *
     * @return MediaType|null null when the file must be rejected
     */
    public function inspect(string $localPath): ?MediaType;
}
