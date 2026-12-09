<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Unit\Domain\Shared;

use Fotokoha\Domain\Shared\ByteSize;
use Fotokoha\Domain\Shared\InvalidValue;
use Fotokoha\Domain\Shared\StorageLimit;
use PHPUnit\Framework\TestCase;

final class StorageLimitTest extends TestCase
{
    public function testAllowsUsageUpToAndIncludingTheMaximum(): void
    {
        $limit = StorageLimit::of(ByteSize::fromBytes(100));

        self::assertTrue($limit->allows(ByteSize::fromBytes(60), ByteSize::fromBytes(40)));
        self::assertFalse($limit->allows(ByteSize::fromBytes(60), ByteSize::fromBytes(41)));
    }

    public function testReportsRemainingSpaceWithoutGoingNegative(): void
    {
        $limit = StorageLimit::of(ByteSize::fromBytes(100));

        self::assertSame(30, $limit->remainingAfter(ByteSize::fromBytes(70))->bytes);
        self::assertSame(0, $limit->remainingAfter(ByteSize::fromBytes(170))->bytes);
    }

    public function testRejectsALimitOfZero(): void
    {
        $this->expectException(InvalidValue::class);

        StorageLimit::of(ByteSize::zero());
    }

    public function testComparesByMaximum(): void
    {
        self::assertTrue(StorageLimit::of(ByteSize::fromBytes(5))->equals(StorageLimit::of(ByteSize::fromBytes(5))));
        self::assertFalse(StorageLimit::of(ByteSize::fromBytes(5))->equals(StorageLimit::of(ByteSize::fromBytes(6))));
    }
}
