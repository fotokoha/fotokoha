<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Unit\Infrastructure;

use Fotokoha\Domain\Shared\FolderName;
use Fotokoha\Infrastructure\System\GuestNameGenerator;
use PHPUnit\Framework\TestCase;

final class GuestNameGeneratorTest extends TestCase
{
    public function testAnEnglishClubGetsEnglishNames(): void
    {
        $generator = new GuestNameGenerator('en');

        for ($i = 0; $i < 200; ++$i) {
            self::assertMatchesRegularExpression('/^guest-[a-z]+-[a-z]+\z/', $generator->oneOffName()->value);
        }
    }

    public function testNamesReadLikeGuestNamesAndSurviveAsFolderNames(): void
    {
        $generator = new GuestNameGenerator();

        for ($i = 0; $i < 200; ++$i) {
            $name = $generator->oneOffName()->value;

            self::assertMatchesRegularExpression('/^gast-[a-z]+-[a-z]+\z/', $name);
            self::assertSame($name.'_7f3a', FolderName::forUploader($name, '7f3a')->value);
        }
    }
}
