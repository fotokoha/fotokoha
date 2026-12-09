<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Unit\Domain\Shared;

use Fotokoha\Domain\Shared\ByteSize;
use Fotokoha\Domain\Shared\LimitExceeded;
use Fotokoha\Domain\Shared\LimitScope;
use Fotokoha\Domain\Shared\StorageLimit;
use PHPUnit\Framework\TestCase;

final class LimitExceededTest extends TestCase
{
    public function testCarriesScopeAndLimit(): void
    {
        $limit = StorageLimit::of(ByteSize::fromBytes(500));

        $exception = LimitExceeded::of(LimitScope::Event, $limit);

        self::assertSame(LimitScope::Event, $exception->scope);
        self::assertSame($limit, $exception->limit);
        self::assertSame('The event limit of 500 bytes would be exceeded.', $exception->getMessage());
    }
}
