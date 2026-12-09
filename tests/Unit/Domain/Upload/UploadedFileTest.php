<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Unit\Domain\Upload;

use Fotokoha\Domain\Shared\ByteSize;
use Fotokoha\Domain\Shared\InvalidValue;
use Fotokoha\Domain\Shared\LimitExceeded;
use Fotokoha\Domain\Shared\LimitScope;
use Fotokoha\Domain\Upload\FileHash;
use Fotokoha\Domain\Upload\FileStatus;
use Fotokoha\Domain\Upload\IllegalFileTransition;
use Fotokoha\Domain\Upload\MediaType;
use Fotokoha\Domain\Upload\OriginalFileName;
use Fotokoha\Domain\Upload\StoredFileName;
use Fotokoha\Domain\Upload\UploadedFile;
use Fotokoha\Domain\Upload\UploadedFileId;
use Fotokoha\Domain\Uploader\UploaderSessionId;
use PHPUnit\Framework\TestCase;

final class UploadedFileTest extends TestCase
{
    public function testStartsAsStoredAndVisible(): void
    {
        $file = self::file();

        self::assertSame(FileStatus::Stored, $file->status());
        self::assertNull($file->statusChangedAt());
        self::assertTrue($file->isVisibleToUploader());
        self::assertTrue($file->occupiesStorage());
        self::assertSame('IMG 4711.JPG', $file->originalName()->value);
        self::assertSame('IMG_4711.jpg', $file->storedName()->value());
        self::assertSame(MediaType::Jpeg, $file->mediaType());
        self::assertSame(4_200_000, $file->size()->bytes);
        self::assertSame(hash('sha256', 'picture'), $file->hash()->value);
        self::assertEquals(new \DateTimeImmutable('2026-12-07 18:31:00 UTC'), $file->uploadedAt());
        self::assertSame('018f4e2a-7b1c-7d3e-9a4f-0000000000f1', $file->id()->value);
        self::assertSame('018f4e2a-7b1c-7d3e-9a4f-0000000000aa', $file->sessionId()->value);
    }

    public function testAcceptsExactlyTwoGibibytes(): void
    {
        $file = self::file(ByteSize::fromGibibytes(2));

        self::assertSame(2 * 1024 ** 3, $file->size()->bytes);
    }

    public function testRejectsMoreThanTwoGibibytes(): void
    {
        try {
            self::file(ByteSize::fromGibibytes(2)->plus(ByteSize::fromBytes(1)));
            self::fail('The file limit was not enforced.');
        } catch (LimitExceeded $exception) {
            self::assertSame(LimitScope::File, $exception->scope);
        }
    }

    public function testRejectsAnEmptyFile(): void
    {
        $this->expectException(InvalidValue::class);

        self::file(ByteSize::zero());
    }

    public function testDisappearsForTheUploaderOnceDeleted(): void
    {
        $file = self::file();
        $now = new \DateTimeImmutable('2026-12-07 19:00:00 UTC');

        $file->deleteByUploader($now);

        self::assertSame(FileStatus::DeletedByUploader, $file->status());
        self::assertSame($now, $file->statusChangedAt());
        self::assertFalse($file->isVisibleToUploader());
        self::assertFalse($file->occupiesStorage());
    }

    public function testDisappearsForTheUploaderOnceCollected(): void
    {
        $file = self::file();
        $now = new \DateTimeImmutable('2026-12-20 08:00:00 UTC');

        $file->markCollected($now);

        self::assertSame(FileStatus::Collected, $file->status());
        self::assertSame($now, $file->statusChangedAt());
        self::assertFalse($file->isVisibleToUploader());
        self::assertFalse($file->occupiesStorage());
    }

    public function testADeletedFileIsNotReportedAsCollected(): void
    {
        $file = self::file();
        $file->deleteByUploader(new \DateTimeImmutable('2026-12-07 19:00:00 UTC'));

        $this->expectExceptionObject(
            IllegalFileTransition::between(FileStatus::DeletedByUploader, FileStatus::Collected),
        );

        $file->markCollected(new \DateTimeImmutable('2026-12-20 08:00:00 UTC'));
    }

    public function testACollectedFileCannotBeDeletedByTheUploader(): void
    {
        $file = self::file();
        $file->markCollected(new \DateTimeImmutable('2026-12-20 08:00:00 UTC'));

        $this->expectException(IllegalFileTransition::class);

        $file->deleteByUploader(new \DateTimeImmutable('2026-12-21 08:00:00 UTC'));
    }

    public function testAFileCannotBeDeletedTwice(): void
    {
        $file = self::file();
        $file->deleteByUploader(new \DateTimeImmutable('2026-12-07 19:00:00 UTC'));

        $this->expectException(IllegalFileTransition::class);

        $file->deleteByUploader(new \DateTimeImmutable('2026-12-07 19:01:00 UTC'));
    }

    private static function file(?ByteSize $size = null): UploadedFile
    {
        $original = OriginalFileName::fromString('IMG 4711.JPG');

        return UploadedFile::record(
            UploadedFileId::fromString('018f4e2a-7b1c-7d3e-9a4f-0000000000f1'),
            UploaderSessionId::fromString('018f4e2a-7b1c-7d3e-9a4f-0000000000aa'),
            $original,
            StoredFileName::fromOriginal($original, MediaType::Jpeg),
            $size ?? ByteSize::fromBytes(4_200_000),
            MediaType::Jpeg,
            FileHash::fromHex(hash('sha256', 'picture')),
            new \DateTimeImmutable('2026-12-07 18:31:00 UTC'),
        );
    }
}
