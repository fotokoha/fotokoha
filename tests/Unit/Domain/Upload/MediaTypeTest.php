<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Unit\Domain\Upload;

use Fotokoha\Domain\Upload\MediaType;
use PHPUnit\Framework\TestCase;

final class MediaTypeTest extends TestCase
{
    public function testCoversTheFormatsOfVersionOne(): void
    {
        $extensions = array_map(static fn (MediaType $type): string => $type->extension(), MediaType::cases());

        self::assertSame(['jpg', 'png', 'heic', 'heif', 'webp', 'gif', 'mp4', 'mov'], $extensions);
    }

    public function testTellsImagesFromVideos(): void
    {
        self::assertTrue(MediaType::Heic->isImage());
        self::assertFalse(MediaType::Heic->isVideo());
        self::assertTrue(MediaType::Mov->isVideo());
        self::assertFalse(MediaType::Mp4->isImage());
    }
}
