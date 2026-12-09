<?php

declare(strict_types=1);

namespace Fotokoha\Domain\Upload;

use Fotokoha\Domain\Shared\InvalidValue;
use Fotokoha\Domain\Shared\Transliteration;

/**
 * The name of a file in the storage target. This is the only way stored
 * file names come into existence: the base is cleaned to safe characters
 * and the extension follows the detected media type, not the uploader's
 * claim. "photo.php.jpg" detected as PNG becomes "photo.php.png", never
 * something a server would execute.
 */
final readonly class StoredFileName
{
    private const MAX_BASE_LENGTH = 100;
    private const FALLBACK_BASE = 'file';
    private const PATTERN = '/^([A-Za-z0-9][A-Za-z0-9._-]{0,119})\.([a-z0-9]{2,5})\z/';

    private function __construct(
        private string $base,
        private string $extension,
    ) {
    }

    public static function fromOriginal(OriginalFileName $original, MediaType $type): self
    {
        $segments = preg_split('#[/\\\\]#', $original->value);
        $lastSegment = false === $segments ? '' : (string) end($segments);

        $withoutExtension = preg_replace('/\.[^.]*$/', '', $lastSegment) ?? '';
        $ascii = Transliteration::toAscii($withoutExtension);
        $safe = preg_replace('/[^A-Za-z0-9._-]+/', '_', $ascii) ?? '';
        $safe = preg_replace('/\.{2,}/', '.', $safe) ?? '';
        $base = rtrim(substr(trim($safe, '._-'), 0, self::MAX_BASE_LENGTH), '._-');

        return new self('' === $base ? self::FALLBACK_BASE : $base, $type->extension());
    }

    public static function fromString(string $value): self
    {
        if (1 !== preg_match(self::PATTERN, $value, $matches) || str_contains($value, '..')) {
            throw new InvalidValue('Not a valid stored file name.');
        }

        return new self($matches[1], $matches[2]);
    }

    /**
     * Distinguishes files with the same name in one folder: "IMG_1.jpg"
     * with number 2 becomes "IMG_1-2.jpg".
     */
    public function numbered(int $number): self
    {
        if ($number < 2) {
            throw new InvalidValue('Numbering of duplicate file names starts at 2.');
        }

        return new self($this->base.'-'.$number, $this->extension);
    }

    public function value(): string
    {
        return $this->base.'.'.$this->extension;
    }

    public function equals(self $other): bool
    {
        return $this->value() === $other->value();
    }
}
