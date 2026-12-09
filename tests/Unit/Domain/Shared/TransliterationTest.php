<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Unit\Domain\Shared;

use Fotokoha\Domain\Shared\Transliteration;
use PHPUnit\Framework\TestCase;

final class TransliterationTest extends TestCase
{
    public function testReplacesKnownLettersAndDropsTheRest(): void
    {
        self::assertSame('Aepfel & Oel, Gruesse aus Lodz', Transliteration::toAscii('Äpfel & Öl, Grüße aus Łódź'));
        self::assertSame('Party ', Transliteration::toAscii('Party 🎉'));
        self::assertSame('ab', Transliteration::toAscii("a\tb\n"));
    }

    public function testYieldsNothingForInvalidUtf8(): void
    {
        self::assertSame('', Transliteration::toAscii("abc\xFF"));
    }
}
