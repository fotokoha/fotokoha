<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Inspection;

use Fotokoha\Application\Port\FileInspector;
use Fotokoha\Domain\Upload\MediaType;

/**
 * Recognises a file by its signature and checks that its structure holds
 * up: images must be readable as such, videos and HEIC must consist of
 * well-formed boxes with the parts a real file has. The name is never
 * looked at.
 */
final readonly class ContentFileInspector implements FileInspector
{
    private const HEIC_BRANDS = ['heic', 'heix', 'heim', 'heis', 'hevc', 'hevx', 'hevm', 'hevs'];
    private const HEIF_BRANDS = ['mif1', 'msf1'];
    private const MP4_BRANDS = ['isom', 'iso2', 'iso4', 'iso5', 'iso6', 'mp41', 'mp42', 'avc1', 'M4V ', 'M4A ', 'mmp4', '3gp4', '3gp5', 'dash'];

    /** @var list<MediaType> */
    private array $accepted;

    /**
     * @param list<string> $acceptedMediaTypes
     */
    public function __construct(array $acceptedMediaTypes)
    {
        $this->accepted = array_map(MediaType::from(...), $acceptedMediaTypes);
    }

    public function inspect(string $localPath): ?MediaType
    {
        $type = $this->recognise($localPath);

        return null !== $type && \in_array($type, $this->accepted, true) ? $type : null;
    }

    private function recognise(string $path): ?MediaType
    {
        $start = @file_get_contents($path, false, null, 0, 12);

        if (false === $start || \strlen($start) < 12) {
            return null;
        }

        return match (true) {
            str_starts_with($start, "\xFF\xD8\xFF") => $this->image($path, \IMAGETYPE_JPEG, MediaType::Jpeg),
            str_starts_with($start, "\x89PNG\r\n\x1A\n") => $this->image($path, \IMAGETYPE_PNG, MediaType::Png),
            str_starts_with($start, 'GIF87a'), str_starts_with($start, 'GIF89a') => $this->image($path, \IMAGETYPE_GIF, MediaType::Gif),
            str_starts_with($start, 'RIFF') && 'WEBP' === substr($start, 8, 4) => $this->image($path, \IMAGETYPE_WEBP, MediaType::Webp),
            default => $this->isoMedia($path),
        };
    }

    /**
     * The signature alone is easy to fake; the image must also parse.
     */
    private function image(string $path, int $imageType, MediaType $type): ?MediaType
    {
        $info = @getimagesize($path);

        if (false === $info || $imageType !== $info[2] || $info[0] < 1 || $info[1] < 1) {
            return null;
        }

        return $type;
    }

    private function isoMedia(string $path): ?MediaType
    {
        $file = IsoMediaFile::read($path);

        if (null === $file) {
            return null;
        }

        // A still image keeps its items in "meta"; a video needs the movie
        // header "moov" and the media data "mdat".
        if ($file->has('meta') && !$file->has('moov')) {
            return match (true) {
                $file->hasBrand(...self::HEIC_BRANDS) => MediaType::Heic,
                $file->hasBrand(...self::HEIF_BRANDS) => MediaType::Heif,
                default => null,
            };
        }

        if (!$file->has('moov') || !$file->has('mdat')) {
            return null;
        }

        return match (true) {
            'qt  ' === $file->majorBrand() => MediaType::Mov,
            $file->hasBrand(...self::MP4_BRANDS) => MediaType::Mp4,
            // QuickTime files from older cameras come without "ftyp".
            null === $file->majorBrand(), $file->hasBrand('qt  ') => MediaType::Mov,
            default => null,
        };
    }
}
