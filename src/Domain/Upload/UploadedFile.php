<?php

declare(strict_types=1);

namespace Fotokoha\Domain\Upload;

use Fotokoha\Domain\Shared\ByteSize;
use Fotokoha\Domain\Shared\InvalidValue;
use Fotokoha\Domain\Shared\LimitExceeded;
use Fotokoha\Domain\Shared\LimitScope;
use Fotokoha\Domain\Uploader\UploaderSessionId;

/**
 * A completely uploaded and verified file in the storage target.
 */
final class UploadedFile
{
    private FileStatus $status = FileStatus::Stored;
    private ?\DateTimeImmutable $statusChangedAt = null;

    private function __construct(
        private readonly UploadedFileId $id,
        private readonly UploaderSessionId $sessionId,
        private readonly OriginalFileName $originalName,
        private readonly StoredFileName $storedName,
        private readonly ByteSize $size,
        private readonly MediaType $mediaType,
        private readonly FileHash $hash,
        private readonly \DateTimeImmutable $uploadedAt,
    ) {
    }

    public static function record(
        UploadedFileId $id,
        UploaderSessionId $sessionId,
        OriginalFileName $originalName,
        StoredFileName $storedName,
        ByteSize $size,
        MediaType $mediaType,
        FileHash $hash,
        \DateTimeImmutable $uploadedAt,
    ): self {
        self::assertAcceptableSize($size);

        return new self($id, $sessionId, $originalName, $storedName, $size, $mediaType, $hash, $uploadedAt);
    }

    /**
     * Also used before an upload starts, with the size the client announces.
     */
    public static function assertAcceptableSize(ByteSize $size): void
    {
        if ($size->isZero()) {
            throw new InvalidValue('An uploaded file must not be empty.');
        }

        $limit = UploadLimits::perFile();

        if (!$limit->allows(ByteSize::zero(), $size)) {
            throw LimitExceeded::of(LimitScope::File, $limit);
        }
    }

    public function deleteByUploader(\DateTimeImmutable $now): void
    {
        $this->changeStatus(FileStatus::DeletedByUploader, $now);
    }

    /**
     * The file is no longer in the storage target: the admin has fetched it.
     */
    public function markCollected(\DateTimeImmutable $now): void
    {
        $this->changeStatus(FileStatus::Collected, $now);
    }

    public function isVisibleToUploader(): bool
    {
        return FileStatus::Stored === $this->status;
    }

    public function occupiesStorage(): bool
    {
        return FileStatus::Stored === $this->status;
    }

    public function id(): UploadedFileId
    {
        return $this->id;
    }

    public function sessionId(): UploaderSessionId
    {
        return $this->sessionId;
    }

    public function originalName(): OriginalFileName
    {
        return $this->originalName;
    }

    public function storedName(): StoredFileName
    {
        return $this->storedName;
    }

    public function size(): ByteSize
    {
        return $this->size;
    }

    public function mediaType(): MediaType
    {
        return $this->mediaType;
    }

    public function hash(): FileHash
    {
        return $this->hash;
    }

    public function uploadedAt(): \DateTimeImmutable
    {
        return $this->uploadedAt;
    }

    public function status(): FileStatus
    {
        return $this->status;
    }

    public function statusChangedAt(): ?\DateTimeImmutable
    {
        return $this->statusChangedAt;
    }

    private function changeStatus(FileStatus $to, \DateTimeImmutable $now): void
    {
        if (FileStatus::Stored !== $this->status) {
            throw IllegalFileTransition::between($this->status, $to);
        }

        $this->status = $to;
        $this->statusChangedAt = $now;
    }
}
