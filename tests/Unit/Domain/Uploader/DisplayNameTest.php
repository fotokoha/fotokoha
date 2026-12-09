<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Unit\Domain\Uploader;

use Fotokoha\Domain\Shared\InvalidValue;
use Fotokoha\Domain\Uploader\DisplayName;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DisplayNameTest extends TestCase
{
    public function testTrimsAndCollapsesWhitespace(): void
    {
        $name = DisplayName::fromString('  Anna   Müller ');

        self::assertSame('Anna Müller', $name->value);
        self::assertTrue($name->equals(DisplayName::fromString('Anna Müller')));
        self::assertFalse($name->equals(DisplayName::fromString('Anna Mueller')));
    }

    public function testKeepsEmojiAndNonLatinScripts(): void
    {
        self::assertSame('Aroha 👩‍👧 Māori', DisplayName::fromString('Aroha 👩‍👧 Māori')->value);
    }

    #[DataProvider('invalidNames')]
    public function testRejectsUnusableNames(string $value): void
    {
        $this->expectException(InvalidValue::class);

        DisplayName::fromString($value);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidNames(): iterable
    {
        yield 'empty' => [''];
        yield 'only spaces' => ['   '];
        yield 'line break' => ["Anna\nMüller"];
        yield 'null byte' => ["Anna\0"];
        yield 'escape sequence' => ["Anna\e[31m"];
        yield 'invalid UTF-8' => ["Anna\xFF"];
        yield 'too long' => [str_repeat('ä', 81)];
    }
}
