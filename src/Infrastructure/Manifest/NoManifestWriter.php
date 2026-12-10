<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Manifest;

use Fotokoha\Application\Port\ManifestWriter;
use Fotokoha\Domain\Event\Event;
use Fotokoha\Domain\Uploader\UploaderSession;

/**
 * Stand-in until work package 7 writes README.md and the XMP sidecars.
 */
final readonly class NoManifestWriter implements ManifestWriter
{
    public function write(Event $event, UploaderSession $session, array $files): void
    {
    }
}
