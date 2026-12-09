<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Unit\Domain\Admin;

use Fotokoha\Domain\Admin\EmailAddress;
use Fotokoha\Domain\Shared\InvalidValue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EmailAddressTest extends TestCase
{
    public function testNormalisesCaseAndWhitespace(): void
    {
        $email = EmailAddress::fromString('  Vorstand@Verein.Example ');

        self::assertSame('vorstand@verein.example', $email->value);
        self::assertTrue($email->equals(EmailAddress::fromString('vorstand@verein.example')));
        self::assertFalse($email->equals(EmailAddress::fromString('kasse@verein.example')));
    }

    #[DataProvider('invalidAddresses')]
    public function testRejectsInvalidAddresses(string $value): void
    {
        $this->expectException(InvalidValue::class);

        EmailAddress::fromString($value);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidAddresses(): iterable
    {
        yield 'empty' => [''];
        yield 'no domain' => ['vorstand@'];
        yield 'no at sign' => ['vorstand.verein.example'];
        yield 'header injection' => ["a@verein.example\nBcc: x@evil.example"];
        yield 'too long' => [str_repeat('a', 250).'@verein.example'];
    }
}
