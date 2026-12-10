<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\System;

use Fotokoha\Application\Port\NameGenerator;
use Fotokoha\Domain\Uploader\DisplayName;

/**
 * One-off names such as "gast-blauer-specht" or "guest-blue-otter", in the
 * club's language: they become folder names the admin reads. The German
 * animals are all grammatically masculine, so every adjective fits every
 * animal.
 */
final readonly class GuestNameGenerator implements NameGenerator
{
    private const ENGLISH_ADJECTIVES = [
        'blue', 'bold', 'brave', 'bright', 'calm', 'clever', 'gentle', 'golden', 'green', 'happy',
        'jolly', 'keen', 'little', 'merry', 'quick', 'quiet', 'red', 'swift', 'white', 'wild',
    ];

    private const ENGLISH_ANIMALS = [
        'badger', 'beaver', 'crane', 'deer', 'dolphin', 'eagle', 'falcon', 'finch', 'fox', 'hare',
        'hedgehog', 'heron', 'kingfisher', 'lynx', 'marten', 'otter', 'owl', 'raven', 'robin', 'sparrow',
        'starling', 'stork', 'swan', 'whale', 'wolf', 'woodpecker', 'wren',
    ];

    private const ADJECTIVES = [
        'blauer', 'bunter', 'flinker', 'froher', 'gelber', 'grauer', 'gruener', 'heller', 'kleiner', 'kluger',
        'leiser', 'munterer', 'mutiger', 'roter', 'ruhiger', 'schneller', 'stiller', 'wacher', 'weisser', 'wilder',
    ];

    private const ANIMALS = [
        'adler', 'biber', 'buntspecht', 'dachs', 'delfin', 'eisvogel', 'falke', 'fink', 'fuchs', 'hase',
        'hirsch', 'igel', 'kauz', 'kiebitz', 'kranich', 'luchs', 'marder', 'otter', 'pirol', 'rabe',
        'reiher', 'specht', 'sperling', 'star', 'storch', 'uhu', 'wal', 'wolf', 'zaunkoenig', 'zeisig',
    ];

    public function __construct(private string $clubLocale = 'de')
    {
    }

    public function oneOffName(): DisplayName
    {
        [$prefix, $adjectives, $animals] = 'en' === $this->clubLocale
            ? ['guest', self::ENGLISH_ADJECTIVES, self::ENGLISH_ANIMALS]
            : ['gast', self::ADJECTIVES, self::ANIMALS];

        return DisplayName::fromString(\sprintf(
            '%s-%s-%s',
            $prefix,
            $adjectives[random_int(0, \count($adjectives) - 1)],
            $animals[random_int(0, \count($animals) - 1)],
        ));
    }
}
