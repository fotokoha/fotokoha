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
