<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Unit\Domain\Upload;

use Fotokoha\Domain\Shared\InvalidValue;
use Fotokoha\Domain\Upload\OriginalFileName;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OriginalFileNameTest extends TestCase
{
    public function testKeepsTheNameAsSent(): void
    {
        self::assertSame('Fête d’été 2026.JPG', OriginalFileName::fromString('Fête d’été 2026.JPG')->value);
    }

    public function testReplacesControlCharacters(): void
    {
        self::assertSame('a b.jpg', OriginalFileName::fromString("a\r\nb.jpg\0")->value);
    }

    #[DataProvider('invalidNames')]
    public function testRejectsUnusableNames(string $value): void
    {
        $this->expectException(InvalidValue::class);

        OriginalFileName::fromString($value);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidNames(): iterable
    {
        yield 'empty' => [''];
        yield 'only control characters' => ["\0\n"];
        yield 'invalid UTF-8' => ["IMG\xFF.jpg"];
        yield 'too long' => [str_repeat('a', 256)];
    }
}
