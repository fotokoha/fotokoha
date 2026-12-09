<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\System;

use Fotokoha\Application\Port\NameGenerator;
use Fotokoha\Domain\Uploader\DisplayName;

/**
 * One-off names such as "gast-blauer-specht". The animals are all
 * grammatically masculine in German, so every adjective fits every animal.
 */
final readonly class GuestNameGenerator implements NameGenerator
{
    private const ADJECTIVES = [
        'blauer', 'bunter', 'flinker', 'froher', 'gelber', 'grauer', 'gruener', 'heller', 'kleiner', 'kluger',
        'leiser', 'munterer', 'mutiger', 'roter', 'ruhiger', 'schneller', 'stiller', 'wacher', 'weisser', 'wilder',
    ];

    private const ANIMALS = [
        'adler', 'biber', 'buntspecht', 'dachs', 'delfin', 'eisvogel', 'falke', 'fink', 'fuchs', 'hase',
        'hirsch', 'igel', 'kauz', 'kiebitz', 'kranich', 'luchs', 'marder', 'otter', 'pirol', 'rabe',
        'reiher', 'specht', 'sperling', 'star', 'storch', 'uhu', 'wal', 'wolf', 'zaunkoenig', 'zeisig',
    ];

    public function oneOffName(): DisplayName
    {
        return DisplayName::fromString(\sprintf(
            'gast-%s-%s',
            self::ADJECTIVES[random_int(0, \count(self::ADJECTIVES) - 1)],
            self::ANIMALS[random_int(0, \count(self::ANIMALS) - 1)],
        ));
    }
}
