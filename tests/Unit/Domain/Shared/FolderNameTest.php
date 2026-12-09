<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Unit\Domain\Shared;

use Fotokoha\Domain\Shared\FolderName;
use Fotokoha\Domain\Shared\InvalidValue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FolderNameTest extends TestCase
{
    public function testAcceptsASafeName(): void
    {
        self::assertSame('2026-12-05_sommerfest', FolderName::fromString('2026-12-05_sommerfest')->value);
    }

    #[DataProvider('unsafeNames')]
    public function testRejectsUnsafeNames(string $value): void
    {
        $this->expectException(InvalidValue::class);

        FolderName::fromString($value);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unsafeNames(): iterable
    {
        yield 'empty' => [''];
        yield 'parent directory' => ['..'];
        yield 'traversal' => ['a/../b'];
        yield 'double dot inside' => ['a..b'];
        yield 'slash' => ['a/b'];
        yield 'backslash' => ['a\\b'];
        yield 'hidden' => ['.htaccess'];
        yield 'uppercase' => ['Sommerfest'];
        yield 'space' => ['sommer fest'];
        yield 'umlaut' => ['frühling'];
        yield 'null byte' => ["a\0b"];
        yield 'trailing newline' => ["abc\n"];
        yield 'too long' => [str_repeat('a', 101)];
    }

    #[DataProvider('labels')]
    public function testBuildsANameFromALabel(string $label, string $expected): void
    {
        self::assertSame($expected, FolderName::fromLabel($label)->value);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function labels(): iterable
    {
        yield 'umlauts' => ['Frühlingsfest in Köln', 'fruehlingsfest-in-koeln'];
        yield 'sharp s and accents' => ['Straßenfest Café', 'strassenfest-cafe'];
        yield 'punctuation' => ['  Sommerfest 2026!!  ', 'sommerfest-2026'];
        yield 'path characters' => ['../../etc/passwd', 'etc-passwd'];
        yield 'long label is cut' => [str_repeat('ab ', 40), rtrim(substr(str_repeat('ab-', 40), 0, 60), '-')];
    }

    public function testRejectsALabelWithoutUsableCharacters(): void
    {
        $this->expectException(InvalidValue::class);

        FolderName::fromLabel('🎉 !!!');
    }

    public function testBuildsTheUploaderFolderFromNameAndShortId(): void
    {
        self::assertSame('anna-mueller_7f3a', FolderName::forUploader('Anna Müller', '7f3a')->value);
        self::assertSame('gast-blauer-specht_c21e', FolderName::forUploader('gast-blauer-specht', 'c21e')->value);
    }

    public function testFallsBackWhenTheNameHasNoUsableCharacters(): void
    {
        self::assertSame('uploader_00ff', FolderName::forUploader('🎉', '00ff')->value);
    }

    public function testEveryGeneratedNameIsAValidFolderName(): void
    {
        $generated = FolderName::forUploader(str_repeat('Ä', 200), 'abcd');

        self::assertTrue($generated->equals(FolderName::fromString($generated->value)));
    }

    #[DataProvider('invalidShortIds')]
    public function testRejectsAMalformedShortId(string $shortId): void
    {
        $this->expectException(InvalidValue::class);

        FolderName::forUploader('Anna', $shortId);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidShortIds(): iterable
    {
        yield 'too short' => ['7f3'];
        yield 'too long' => ['7f3a1'];
        yield 'uppercase' => ['7F3A'];
        yield 'traversal' => ['../x'];
    }
}
