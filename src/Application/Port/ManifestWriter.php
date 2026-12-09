<?php

declare(strict_types=1);

namespace Fotokoha\Application\Port;

use Fotokoha\Domain\Event\Event;
use Fotokoha\Domain\Upload\UploadedFile;
use Fotokoha\Domain\Uploader\UploaderSession;

interface ManifestWriter
{
    /**
     * Rewrites the README.md of the uploader folder and, when attribution
     * is requested, the XMP sidecar of every listed file.
     *
     * @param list<UploadedFile> $files the files currently lying in the folder
     */
    public function write(Event $event, UploaderSession $session, array $files): void;
}
