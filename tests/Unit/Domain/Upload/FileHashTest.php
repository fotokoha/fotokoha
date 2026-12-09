<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Unit\Domain\Upload;

use Fotokoha\Domain\Shared\InvalidValue;
use Fotokoha\Domain\Upload\FileHash;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FileHashTest extends TestCase
{
    public function testAcceptsASha256HexDigest(): void
    {
        $digest = hash('sha256', 'picture');
        $hash = FileHash::fromHex($digest);

        self::assertSame($digest, $hash->value);
        self::assertTrue($hash->equals(FileHash::fromHex($digest)));
        self::assertFalse($hash->equals(FileHash::fromHex(hash('sha256', 'other'))));
    }

    #[DataProvider('invalidDigests')]
    public function testRejectsAnythingElse(string $value): void
    {
        $this->expectException(InvalidValue::class);

        FileHash::fromHex($value);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidDigests(): iterable
    {
        yield 'empty' => [''];
        yield 'md5' => [md5('picture')];
        yield 'uppercase' => [strtoupper(hash('sha256', 'picture'))];
        yield 'not hex' => [str_repeat('g', 64)];
    }
}
