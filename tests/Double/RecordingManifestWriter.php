<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Double;

use Fotokoha\Application\Port\ManifestWriter;
use Fotokoha\Domain\Event\Event;
use Fotokoha\Domain\Upload\UploadedFile;
use Fotokoha\Domain\Uploader\UploaderSession;

final class RecordingManifestWriter implements ManifestWriter
{
    /**
     * @var array<string, list<string>> folder path => listed file names of the latest manifest
     */
    private array $manifests = [];

    private int $writes = 0;

    public function write(Event $event, UploaderSession $session, array $files): void
    {
        ++$this->writes;
        $this->manifests[$event->folder()->value.'/'.$session->folder()->value] = array_map(
            static fn (UploadedFile $file): string => $file->storedName()->value(),
            $files,
        );
    }

    /**
     * @return list<string>|null null when no manifest was written for the folder
     */
    public function listedIn(string $folderPath): ?array
    {
        return $this->manifests[$folderPath] ?? null;
    }

    public function writes(): int
    {
        return $this->writes;
    }
}
