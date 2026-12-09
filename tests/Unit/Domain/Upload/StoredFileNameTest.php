<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Unit\Domain\Upload;

use Fotokoha\Domain\Shared\InvalidValue;
use Fotokoha\Domain\Upload\MediaType;
use Fotokoha\Domain\Upload\OriginalFileName;
use Fotokoha\Domain\Upload\StoredFileName;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StoredFileNameTest extends TestCase
{
    #[DataProvider('originals')]
    public function testBuildsASafeNameWithTheDetectedExtension(string $original, MediaType $type, string $expected): void
    {
        $stored = StoredFileName::fromOriginal(OriginalFileName::fromString($original), $type);

        self::assertSame($expected, $stored->value());
        self::assertTrue($stored->equals(StoredFileName::fromString($expected)));
    }

    /**
     * @return iterable<string, array{string, MediaType, string}>
     */
    public static function originals(): iterable
    {
        yield 'plain' => ['IMG_4711.jpg', MediaType::Jpeg, 'IMG_4711.jpg'];
        yield 'extension follows detected type' => ['IMG_4711.JPG', MediaType::Png, 'IMG_4711.png'];
        yield 'script disguised as image' => ['shell.php', MediaType::Jpeg, 'shell.jpg'];
        yield 'double extension' => ['shell.php.jpg', MediaType::Jpeg, 'shell.php.jpg'];
        yield 'no extension' => ['video', MediaType::Mp4, 'video.mp4'];
        yield 'unix path' => ['../../etc/passwd', MediaType::Jpeg, 'passwd.jpg'];
        yield 'windows path' => ['C:\\Users\\anna\\Bild 1.jpeg', MediaType::Jpeg, 'Bild_1.jpg'];
        yield 'hidden file' => ['.htaccess', MediaType::Jpeg, 'file.jpg'];
        yield 'dots only' => ['....', MediaType::Jpeg, 'file.jpg'];
        yield 'umlauts and spaces' => ['Grüße vom Fest (2).heic', MediaType::Heic, 'Gruesse_vom_Fest_2.heic'];
        yield 'emoji only' => ['🎉.mov', MediaType::Mov, 'file.mov'];
        yield 'repeated dots' => ['a...b.jpg', MediaType::Jpeg, 'a.b.jpg'];
        yield 'overlong' => [str_repeat('a', 200).'.jpg', MediaType::Jpeg, str_repeat('a', 100).'.jpg'];
    }

    public function testNumbersDuplicates(): void
    {
        $stored = StoredFileName::fromString('IMG_4711.jpg');

        self::assertSame('IMG_4711-2.jpg', $stored->numbered(2)->value());
        self::assertSame('IMG_4711-13.jpg', $stored->numbered(13)->value());
        self::assertFalse($stored->equals($stored->numbered(2)));
    }

    public function testNumberingStartsAtTwo(): void
    {
        $this->expectException(InvalidValue::class);

        StoredFileName::fromString('IMG_4711.jpg')->numbered(1);
    }

    #[DataProvider('invalidStoredNames')]
    public function testRejectsUnsafeStoredNames(string $value): void
    {
        $this->expectException(InvalidValue::class);

        StoredFileName::fromString($value);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidStoredNames(): iterable
    {
        yield 'empty' => [''];
        yield 'no extension' => ['IMG_4711'];
        yield 'traversal' => ['../IMG_4711.jpg'];
        yield 'double dot' => ['IMG..jpg'];
        yield 'hidden' => ['.htaccess'];
        yield 'slash' => ['a/b.jpg'];
        yield 'space' => ['a b.jpg'];
        yield 'trailing newline' => ["IMG_4711.jpg\n"];
    }
}
