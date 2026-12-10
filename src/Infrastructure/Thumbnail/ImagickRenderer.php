<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Thumbnail;

use Fotokoha\Domain\Upload\MediaType;

/**
 * Previews with Imagick where the host offers it: less memory for large
 * pictures, and HEIC when the installed ImageMagick can read it.
 */
final class ImagickRenderer
{
    private const MEMORY_LIMIT = 128 * 1024 * 1024;

    public static function isAvailable(): bool
    {
        return \extension_loaded('imagick');
    }

    public function supports(MediaType $type): bool
    {
        $format = self::formatOf($type);

        return null !== $format && self::isAvailable() && [] !== \Imagick::queryFormats(strtoupper($format));
    }

    public function render(string $path, MediaType $type, int $maxEdge, int $quality): ?string
    {
        $format = self::formatOf($type);

        if (null === $format || !$this->supports($type)) {
            return null;
        }

        $image = new \Imagick();

        try {
            \Imagick::setResourceLimit(\Imagick::RESOURCETYPE_MEMORY, self::MEMORY_LIMIT);
            \Imagick::setResourceLimit(\Imagick::RESOURCETYPE_MAP, self::MEMORY_LIMIT);

            // Lets the JPEG decoder scale down while reading. Only for
            // pictures that are larger: given a small one, the decoder
            // would scale it up.
            $image->pingImage($format.':'.$path.'[0]');

            if (min($image->getImageWidth(), $image->getImageHeight()) > $maxEdge * 2) {
                $image->setOption('jpeg:size', \sprintf('%1$dx%1$d', $maxEdge * 2));
            }

            $image->clear();
            // The format is named explicitly, so ImageMagick never guesses
            // a decoder from the content; "[0]" takes the first frame only.
            $image->readImage($format.':'.$path.'[0]');
            $this->upright($image);

            // Only ever shrink; a small picture stays as it is.
            if (max($image->getImageWidth(), $image->getImageHeight()) > $maxEdge) {
                $image->thumbnailImage($maxEdge, $maxEdge, true);
            }

            $image->setImageBackgroundColor('white');
            $image->setImageAlphaChannel(\Imagick::ALPHACHANNEL_REMOVE);
            $image->stripImage();
            $image->setImageFormat('jpeg');
            $image->setImageCompressionQuality($quality);

            $jpeg = $image->getImageBlob();

            return '' === $jpeg ? null : $jpeg;
        } catch (\ImagickException) {
            return null;
        } finally {
            $image->clear();
        }
    }

    private function upright(\Imagick $image): void
    {
        $orientation = $image->getImageOrientation();

        if (\in_array($orientation, [\Imagick::ORIENTATION_TOPRIGHT, \Imagick::ORIENTATION_LEFTTOP, \Imagick::ORIENTATION_RIGHTBOTTOM], true)) {
            $image->flopImage();
        } elseif (\Imagick::ORIENTATION_BOTTOMLEFT === $orientation) {
            $image->flipImage();
        }

        $degrees = match ($orientation) {
            \Imagick::ORIENTATION_BOTTOMRIGHT => 180,
            \Imagick::ORIENTATION_RIGHTTOP, \Imagick::ORIENTATION_RIGHTBOTTOM => 90,
            \Imagick::ORIENTATION_LEFTBOTTOM, \Imagick::ORIENTATION_LEFTTOP => 270,
            default => 0,
        };

        if (0 !== $degrees) {
            $image->rotateImage('white', $degrees);
        }

        $image->setImageOrientation(\Imagick::ORIENTATION_TOPLEFT);
    }

    private static function formatOf(MediaType $type): ?string
    {
        return match ($type) {
            MediaType::Jpeg => 'jpeg',
            MediaType::Png => 'png',
            MediaType::Gif => 'gif',
            MediaType::Webp => 'webp',
            MediaType::Heic, MediaType::Heif => 'heic',
            default => null,
        };
    }
}
