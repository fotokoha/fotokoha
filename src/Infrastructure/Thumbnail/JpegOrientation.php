<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Thumbnail;

/**
 * Reads the EXIF orientation of a JPEG without the exif extension, which
 * plain webspace does not always have. Phones store portrait pictures
 * sideways and rely on this value.
 */
final class JpegOrientation
{
    private const UPRIGHT = 1;
    private const ORIENTATION_TAG = 0x0112;
    private const SEARCH_LIMIT = 262144;

    /**
     * @return int<1, 8> the EXIF orientation; 1 (upright) when none is recorded
     */
    public static function of(string $path): int
    {
        $data = @file_get_contents($path, false, null, 0, self::SEARCH_LIMIT);

        if (false === $data || !str_starts_with($data, "\xFF\xD8")) {
            return self::UPRIGHT;
        }

        $position = 2;
        $length = \strlen($data);

        while ($position + 4 <= $length && "\xFF" === $data[$position]) {
            $marker = \ord($data[$position + 1]);
            $size = (\ord($data[$position + 2]) << 8) | \ord($data[$position + 3]);

            if (0xDA === $marker || $size < 2) {
                break;
            }

            if (0xE1 === $marker && 'Exif' === substr($data, $position + 4, 4)) {
                return self::fromTiff(substr($data, $position + 10, $size - 8));
            }

            $position += 2 + $size;
        }

        return self::UPRIGHT;
    }

    /**
     * @return int<1, 8>
     */
    private static function fromTiff(string $tiff): int
    {
        $littleEndian = match (substr($tiff, 0, 2)) {
            'II' => true,
            'MM' => false,
            default => null,
        };

        if (null === $littleEndian || \strlen($tiff) < 14) {
            return self::UPRIGHT;
        }

        $short = $littleEndian ? 'v' : 'n';
        $long = $littleEndian ? 'V' : 'N';

        /** @var array{1: int} $offset */
        $offset = unpack($long, substr($tiff, 4, 4));
        $directory = $offset[1];

        if ($directory + 2 > \strlen($tiff)) {
            return self::UPRIGHT;
        }

        /** @var array{1: int} $count */
        $count = unpack($short, substr($tiff, $directory, 2));

        for ($entry = 0; $entry < $count[1]; ++$entry) {
            $at = $directory + 2 + 12 * $entry;

            if ($at + 12 > \strlen($tiff)) {
                break;
            }

            /** @var array{1: int} $tag */
            $tag = unpack($short, substr($tiff, $at, 2));

            if (self::ORIENTATION_TAG === $tag[1]) {
                /** @var array{1: int} $value */
                $value = unpack($short, substr($tiff, $at + 8, 2));

                return $value[1] >= 1 && $value[1] <= 8 ? $value[1] : self::UPRIGHT;
            }
        }

        return self::UPRIGHT;
    }
}
