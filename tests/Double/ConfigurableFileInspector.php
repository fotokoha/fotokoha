<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Double;

use Fotokoha\Application\Port\FileInspector;
use Fotokoha\Domain\Upload\MediaType;

final class ConfigurableFileInspector implements FileInspector
{
    private ?MediaType $verdict = MediaType::Jpeg;

    public function inspect(string $localPath): ?MediaType
    {
        return $this->verdict;
    }

    public function willDetect(MediaType $type): void
    {
        $this->verdict = $type;
    }

    public function willRejectEverything(): void
    {
        $this->verdict = null;
    }
}
