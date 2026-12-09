<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Unit\Domain\Event;

use Fotokoha\Domain\Event\LinkToken;
use Fotokoha\Domain\Shared\InvalidValue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LinkTokenTest extends TestCase
{
    private const TOKEN = 'Xk3_aB-9dEfGhIjKlMnOpQ';

    public function testAcceptsTwentyTwoUrlSafeCharacters(): void
    {
        $token = LinkToken::fromString(self::TOKEN);

        self::assertSame(self::TOKEN, $token->value);
        self::assertTrue($token->equals(LinkToken::fromString(self::TOKEN)));
        self::assertFalse($token->equals(LinkToken::fromString('Yk3_aB-9dEfGhIjKlMnOpQ')));
    }

    #[DataProvider('invalidTokens')]
    public function testRejectsWeakOrUnsafeTokens(string $value): void
    {
        $this->expectException(InvalidValue::class);

        LinkToken::fromString($value);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidTokens(): iterable
    {
        yield 'empty' => [''];
        yield 'too short' => [substr(self::TOKEN, 0, 21)];
        yield 'too long' => [str_repeat('a', 65)];
        yield 'slash' => ['Xk3/aB-9dEfGhIjKlMnOpQ'];
        yield 'plus' => ['Xk3+aB-9dEfGhIjKlMnOpQ'];
        yield 'trailing newline' => [self::TOKEN."\n"];
    }
}
