<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Http\Twig;

use Fotokoha\Domain\Shared\ByteSize;
use Twig\Attribute\AsTwigFilter;

final readonly class FormatExtension
{
    private const UNITS = ['B', 'KB', 'MB', 'GB', 'TB'];

    /**
     * Example: 1610612736 bytes become "1,5 GB" in German.
     */
    #[AsTwigFilter('bytes')]
    public function bytes(ByteSize $size, string $locale = 'de'): string
    {
        $value = (float) $size->bytes;
        $unit = 0;

        while ($value >= 1024 && $unit < \count(self::UNITS) - 1) {
            $value /= 1024;
            ++$unit;
        }

        $formatter = new \NumberFormatter($locale, \NumberFormatter::DECIMAL);
        $formatter->setAttribute(\NumberFormatter::MAX_FRACTION_DIGITS, 0 === $unit || $value >= 100 ? 0 : 1);

        // A no-break space keeps number and unit on one line.
        return $formatter->format($value)."\u{00A0}".self::UNITS[$unit];
    }
}
