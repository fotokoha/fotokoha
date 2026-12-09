<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Unit\Domain\Event;

use Fotokoha\Domain\Event\RightsDeclaration;
use Fotokoha\Domain\Shared\InvalidValue;
use PHPUnit\Framework\TestCase;

final class RightsDeclarationTest extends TestCase
{
    public function testStartsAtVersionOne(): void
    {
        $declaration = RightsDeclaration::initial("  I grant the club the right to use my pictures.\n");

        self::assertSame(1, $declaration->version);
        self::assertSame('I grant the club the right to use my pictures.', $declaration->text);
    }

    public function testARevisionRaisesTheVersion(): void
    {
        $revised = RightsDeclaration::initial('First wording.')->revised('Second wording.');

        self::assertSame(2, $revised->version);
        self::assertSame('Second wording.', $revised->text);
    }

    public function testAnUnchangedTextKeepsTheVersion(): void
    {
        $declaration = RightsDeclaration::initial('Same wording.');

        self::assertSame($declaration, $declaration->revised(' Same wording. '));
    }

    public function testCanBeRestoredWithItsVersion(): void
    {
        self::assertSame(7, RightsDeclaration::restore('Wording.', 7)->version);
    }

    public function testRejectsAVersionBelowOne(): void
    {
        $this->expectException(InvalidValue::class);

        RightsDeclaration::restore('Wording.', 0);
    }

    public function testRejectsAnEmptyText(): void
    {
        $this->expectException(InvalidValue::class);

        RightsDeclaration::initial("  \n ");
    }

    public function testRejectsAnOverlongText(): void
    {
        $this->expectException(InvalidValue::class);

        RightsDeclaration::initial(str_repeat('ä', 20001));
    }
}
