<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Unit\Domain\Shared;

use Fotokoha\Domain\Event\EventId;
use Fotokoha\Domain\Shared\InvalidValue;
use Fotokoha\Domain\Uploader\UploaderSessionId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class IdentifierTest extends TestCase
{
    private const UUID = '018f4e2a-7b1c-7d3e-9a4f-1234567890ab';

    public function testKeepsItsValue(): void
    {
        self::assertSame(self::UUID, EventId::fromString(self::UUID)->value);
    }

    public function testEqualsOnlyTheSameTypeWithTheSameValue(): void
    {
        $id = EventId::fromString(self::UUID);

        self::assertTrue($id->equals(EventId::fromString(self::UUID)));
        self::assertFalse($id->equals(EventId::fromString('018f4e2a-7b1c-7d3e-9a4f-1234567890ac')));
        self::assertFalse($id->equals(UploaderSessionId::fromString(self::UUID)));
    }

    #[DataProvider('invalidValues')]
    public function testRejectsAnythingButALowercaseUuid(string $value): void
    {
        $this->expectException(InvalidValue::class);

        EventId::fromString($value);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidValues(): iterable
    {
        yield 'empty' => [''];
        yield 'uppercase' => ['018F4E2A-7B1C-7D3E-9A4F-1234567890AB'];
        yield 'too short' => ['018f4e2a-7b1c-7d3e-9a4f-1234567890a'];
        yield 'trailing newline' => [self::UUID."\n"];
        yield 'path' => ['../../etc/passwd'];
    }
}
