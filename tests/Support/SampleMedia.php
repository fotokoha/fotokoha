<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Support;

/**
 * Small but structurally genuine media files for tests. Images come from
 * GD; the box-based formats are assembled by hand.
 */
final class SampleMedia
{
    public static function jpeg(int $width = 40, int $height = 30): string
    {
        return self::image($width, $height, static fn (\GdImage $image) => imagejpeg($image));
    }

    /**
     * A landscape JPEG, left half red and right half blue, that claims
     * the given EXIF orientation the way a phone camera does.
     *
     * @param int<1, 8> $orientation
     */
    public static function jpegWithOrientation(int $orientation, int $width = 80, int $height = 40): string
    {
        $image = imagecreatetruecolor(max(2, $width), max(1, $height));
        \assert(false !== $image);
        imagefilledrectangle($image, 0, 0, intdiv($width, 2) - 1, $height, (int) imagecolorallocate($image, 220, 0, 0));
        imagefilledrectangle($image, intdiv($width, 2), 0, $width, $height, (int) imagecolorallocate($image, 0, 0, 220));
        ob_start();
        imagejpeg($image, null, 95);
        $jpeg = (string) ob_get_clean();

        $tiff = "MM\0\x2A".pack('N', 8).pack('n', 1).pack('nnNnn', 0x0112, 3, 1, $orientation, 0).pack('N', 0);
        $exif = "Exif\0\0".$tiff;

        return "\xFF\xD8\xFF\xE1".pack('n', 2 + \strlen($exif)).$exif.substr($jpeg, 2);
    }

    public static function png(): string
    {
        return self::image(40, 30, static fn (\GdImage $image) => imagepng($image));
    }

    public static function gif(): string
    {
        return self::image(40, 30, static fn (\GdImage $image) => imagegif($image));
    }

    public static function webp(): string
    {
        return self::image(40, 30, static fn (\GdImage $image) => imagewebp($image));
    }

    public static function mp4(int $mediaBytes = 64): string
    {
        return self::box('ftyp', "isom\0\0\2\0isomiso2mp41")
            .self::box('moov', self::box('mvhd', str_repeat("\0", 100)))
            .self::box('mdat', str_repeat("\x5A", $mediaBytes));
    }

    public static function mov(): string
    {
        return self::box('ftyp', "qt  \0\0\2\0qt  ")
            .self::box('wide', '')
            .self::box('mdat', str_repeat("\x5A", 64))
            .self::box('moov', self::box('mvhd', str_repeat("\0", 100)));
    }

    public static function heic(): string
    {
        return self::box('ftyp', "heic\0\0\0\0mif1heic")
            .self::box('meta', "\0\0\0\0".self::box('hdlr', str_repeat("\0", 25)))
            .self::box('mdat', str_repeat("\x5A", 64));
    }

    public static function heif(): string
    {
        return self::box('ftyp', "mif1\0\0\0\0mif1avc1")
            .self::box('meta', "\0\0\0\0".self::box('hdlr', str_repeat("\0", 25)))
            .self::box('mdat', str_repeat("\x5A", 64));
    }

    public static function box(string $type, string $payload): string
    {
        return pack('N', 8 + \strlen($payload)).$type.$payload;
    }

    /**
     * @param \Closure(\GdImage): bool $encode
     */
    private static function image(int $width, int $height, \Closure $encode): string
    {
        $image = imagecreatetruecolor(max(1, $width), max(1, $height));
        \assert(false !== $image);
        $colour = imagecolorallocate($image, 22, 140, 136);
        \assert(false !== $colour);
        imagefilledrectangle($image, 0, 0, $width, $height, $colour);

        ob_start();
        $encode($image);

        return (string) ob_get_clean();
    }
}
