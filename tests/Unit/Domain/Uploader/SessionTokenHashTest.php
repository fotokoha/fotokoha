<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Unit\Domain\Uploader;

use Fotokoha\Domain\Shared\InvalidValue;
use Fotokoha\Domain\Uploader\SessionTokenHash;
use PHPUnit\Framework\TestCase;

final class SessionTokenHashTest extends TestCase
{
    private const TOKEN = 'q7Zr0mW1c9Xb4Tn8Lk2Jh6Gf3Ds5Aa0Pp9Oo8Ii7Uu6';

    public function testStoresOnlyTheHashOfTheToken(): void
    {
        $hash = SessionTokenHash::fromToken(self::TOKEN);

        self::assertSame(hash('sha256', self::TOKEN), $hash->value);
        self::assertStringNotContainsString(self::TOKEN, $hash->value);
    }

    public function testMatchesOnlyItsOwnToken(): void
    {
        $hash = SessionTokenHash::fromToken(self::TOKEN);

        self::assertTrue($hash->matches(self::TOKEN));
        self::assertFalse($hash->matches(self::TOKEN.'x'));
        self::assertFalse($hash->matches(''));
    }

    public function testCanBeRestoredFromAStoredHash(): void
    {
        $restored = SessionTokenHash::fromHash(hash('sha256', self::TOKEN));

        self::assertTrue($restored->matches(self::TOKEN));
    }

    public function testRejectsATokenWithLessThan256Bits(): void
    {
        $this->expectException(InvalidValue::class);

        SessionTokenHash::fromToken(substr(self::TOKEN, 0, 42));
    }

    public function testRejectsAMalformedHash(): void
    {
        $this->expectException(InvalidValue::class);

        SessionTokenHash::fromHash(strtoupper(hash('sha256', self::TOKEN)));
    }
}
