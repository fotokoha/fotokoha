<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Thumbnail;

use Fotokoha\Domain\Upload\MediaType;

/**
 * Previews with GD, which every supported host has. GD decodes the whole
 * picture into memory, so very large pictures are skipped when the memory
 * limit would not hold them.
 */
final class GdRenderer
{
    private const BYTES_PER_PIXEL = 5;

    public function render(string $path, MediaType $type, int $maxEdge, int $quality): ?string
    {
        $size = @getimagesize($path);

        if (false === $size || !$this->fitsIntoMemory($size[0], $size[1])) {
            return null;
        }

        $source = match ($type) {
            MediaType::Jpeg => @imagecreatefromjpeg($path),
            MediaType::Png => @imagecreatefrompng($path),
            MediaType::Gif => @imagecreatefromgif($path),
            MediaType::Webp => \function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
            default => false,
        };

        if (false === $source) {
            return null;
        }

        $scale = min(1, $maxEdge / max(imagesx($source), imagesy($source)));
        $width = max(1, (int) round(imagesx($source) * $scale));
        $height = max(1, (int) round(imagesy($source) * $scale));
        $preview = imagecreatetruecolor($width, $height);

        if (false === $preview) {
            return null;
        }

        // Transparent areas become white instead of black.
        imagefill($preview, 0, 0, (int) imagecolorallocate($preview, 255, 255, 255));
        imagecopyresampled($preview, $source, 0, 0, 0, 0, $width, $height, imagesx($source), imagesy($source));

        if (MediaType::Jpeg === $type) {
            $preview = $this->upright($preview, JpegOrientation::of($path));
        }

        ob_start();
        $written = imagejpeg($preview, null, $quality);
        $jpeg = (string) ob_get_clean();

        return $written && '' !== $jpeg ? $jpeg : null;
    }

    private function upright(\GdImage $image, int $orientation): \GdImage
    {
        if (\in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, 4 === $orientation ? \IMG_FLIP_VERTICAL : \IMG_FLIP_HORIZONTAL);
        }

        // imagerotate() turns counter-clockwise.
        $degrees = match ($orientation) {
            3 => 180,
            5, 8 => 90,
            6, 7 => 270,
            default => 0,
        };

        if (0 === $degrees) {
            return $image;
        }

        $rotated = imagerotate($image, $degrees, 0);

        return false === $rotated ? $image : $rotated;
    }

    private function fitsIntoMemory(int $width, int $height): bool
    {
        $limit = self::bytes(\ini_get('memory_limit'));

        return $limit <= 0 || $width * $height * self::BYTES_PER_PIXEL < $limit - memory_get_usage();
    }

    private static function bytes(string $setting): int
    {
        $number = (int) $setting;

        return match (strtoupper(substr(trim($setting), -1))) {
            'G' => $number * 1024 ** 3,
            'M' => $number * 1024 ** 2,
            'K' => $number * 1024,
            default => $number,
        };
    }
}
