<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Unit\Domain\Shared;

use Fotokoha\Domain\Shared\ByteSize;
use Fotokoha\Domain\Shared\InvalidValue;
use PHPUnit\Framework\TestCase;

final class ByteSizeTest extends TestCase
{
    public function testConvertsBinaryUnits(): void
    {
        self::assertSame(1_048_576, ByteSize::fromMebibytes(1)->bytes);
        self::assertSame(2_147_483_648, ByteSize::fromGibibytes(2)->bytes);
        self::assertSame(0, ByteSize::zero()->bytes);
    }

    public function testRejectsNegativeSizes(): void
    {
        $this->expectException(InvalidValue::class);

        ByteSize::fromBytes(-1);
    }

    public function testAddsAndCompares(): void
    {
        $sum = ByteSize::fromBytes(40)->plus(ByteSize::fromBytes(2));

        self::assertTrue($sum->equals(ByteSize::fromBytes(42)));
        self::assertTrue($sum->isGreaterThan(ByteSize::fromBytes(41)));
        self::assertFalse($sum->isGreaterThan(ByteSize::fromBytes(42)));
        self::assertFalse($sum->isZero());
        self::assertTrue(ByteSize::zero()->isZero());
    }
}
