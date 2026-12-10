<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Inspection;

/**
 * Reads the top-level boxes of an ISO base media file, the container of
 * MP4, MOV and HEIC/HEIF. Only box headers are read, so even a 2 GB video
 * is inspected in milliseconds.
 */
final readonly class IsoMediaFile
{
    private const MAX_BOXES = 10000;

    /**
     * @param list<string> $boxes  types of the top-level boxes, in order
     * @param list<string> $brands major brand first, then the compatible brands; empty without an "ftyp" box
     */
    private function __construct(
        public array $boxes,
        public array $brands,
    ) {
    }

    /**
     * @return self|null null when the boxes do not exactly fill the file
     */
    public static function read(string $path): ?self
    {
        $size = @filesize($path);
        $file = @fopen($path, 'r');

        if (false === $size || false === $file) {
            return null;
        }

        try {
            return self::walk($file, $size);
        } finally {
            fclose($file);
        }
    }

    public function has(string $box): bool
    {
        return \in_array($box, $this->boxes, true);
    }

    public function hasBrand(string ...$brands): bool
    {
        return [] !== array_intersect($brands, $this->brands);
    }

    public function majorBrand(): ?string
    {
        return $this->brands[0] ?? null;
    }

    /**
     * @param resource $file
     */
    private static function walk($file, int $fileSize): ?self
    {
        $boxes = [];
        $brands = [];
        $position = 0;

        while ($position < $fileSize) {
            if (\count($boxes) >= self::MAX_BOXES || 0 !== fseek($file, $position)) {
                return null;
            }

            $header = fread($file, 16);

            if (false === $header || \strlen($header) < 8) {
                return null;
            }

            /** @var array{size: int, type: string} $box */
            $box = unpack('Nsize/a4type', $header);
            $boxSize = $box['size'];
            $headerSize = 8;

            if (1 === $boxSize) {
                if (\strlen($header) < 16) {
                    return null;
                }

                /** @var array{size: int} $large */
                $large = unpack('Jsize', substr($header, 8));
                $boxSize = $large['size'];
                $headerSize = 16;
            } elseif (0 === $boxSize) {
                $boxSize = $fileSize - $position;
            }

            if (1 !== preg_match('/^[\x20-\x7E\xA9]{4}\z/', $box['type']) || $boxSize < $headerSize || $boxSize > $fileSize - $position) {
                return null;
            }

            if ('ftyp' === $box['type'] && [] === $brands) {
                $brands = self::brands($file, $position + $headerSize, $boxSize - $headerSize);
            }

            $boxes[] = $box['type'];
            $position += $boxSize;
        }

        return [] === $boxes ? null : new self($boxes, $brands);
    }

    /**
     * @param resource $file
     *
     * @return list<string>
     */
    private static function brands($file, int $start, int $length): array
    {
        if ($length < 8 || $length > 4096 || 0 !== fseek($file, $start)) {
            return [];
        }

        $content = fread($file, $length);

        if (false === $content || \strlen($content) < 8) {
            return [];
        }

        // Major brand, four bytes of minor version, then compatible brands.
        $compatible = substr($content, 8, intdiv(\strlen($content) - 8, 4) * 4);

        return array_values(array_unique([
            substr($content, 0, 4),
            ...('' === $compatible ? [] : str_split($compatible, 4)),
        ]));
    }
}
