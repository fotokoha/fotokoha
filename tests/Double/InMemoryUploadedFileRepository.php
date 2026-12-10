<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Double;

use Fotokoha\Application\Port\UploadedFileRepository;
use Fotokoha\Domain\Event\EventId;
use Fotokoha\Domain\Shared\ByteSize;
use Fotokoha\Domain\Upload\UploadedFile;
use Fotokoha\Domain\Upload\UploadedFileId;
use Fotokoha\Domain\Uploader\UploaderSessionId;

final class InMemoryUploadedFileRepository implements UploadedFileRepository
{
    /**
     * @var array<string, UploadedFile>
     */
    private array $files = [];

    public function __construct(private readonly InMemoryUploaderSessionRepository $sessions)
    {
    }

    public function save(UploadedFile $file): void
    {
        $this->files[$file->id()->value] = $file;
    }

    public function ofId(UploadedFileId $id): ?UploadedFile
    {
        return $this->files[$id->value] ?? null;
    }

    public function removeOfSession(UploaderSessionId $sessionId): void
    {
        foreach ($this->ofSession($sessionId) as $file) {
            unset($this->files[$file->id()->value]);
        }
    }

    public function ofSession(UploaderSessionId $sessionId): array
    {
        return array_values(array_filter(
            $this->files,
            static fn (UploadedFile $file): bool => $file->sessionId()->equals($sessionId),
        ));
    }

    public function ofEvent(EventId $eventId): array
    {
        $files = [];

        foreach ($this->sessions->ofEvent($eventId) as $session) {
            $files = [...$files, ...$this->ofSession($session->id())];
        }

        return $files;
    }

    public function storedBytesOfSession(UploaderSessionId $sessionId): ByteSize
    {
        return self::storedBytes($this->ofSession($sessionId));
    }

    public function storedBytesOfEvent(EventId $eventId): ByteSize
    {
        return self::storedBytes($this->ofEvent($eventId));
    }

    /**
     * @param list<UploadedFile> $files
     */
    private static function storedBytes(array $files): ByteSize
    {
        $total = ByteSize::zero();

        foreach ($files as $file) {
            if ($file->occupiesStorage()) {
                $total = $total->plus($file->size());
            }
        }

        return $total;
    }
}
