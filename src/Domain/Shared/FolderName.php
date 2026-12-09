<?php

declare(strict_types=1);

namespace Fotokoha\Domain\Shared;

/**
 * A single path segment in the storage target. This is the only way folder
 * names come into existence, which rules out path traversal.
 */
final readonly class FolderName
{
    private const MAX_LENGTH = 100;
    private const MAX_LABEL_LENGTH = 60;
    private const PATTERN = '/^[a-z0-9][a-z0-9._-]*\z/';
    private const SHORT_ID = '/^[0-9a-f]{4}\z/';
    private const FALLBACK_UPLOADER = 'uploader';

    private function __construct(public string $value)
    {
    }

    public static function fromString(string $value): self
    {
        if (\strlen($value) > self::MAX_LENGTH
            || 1 !== preg_match(self::PATTERN, $value)
            || str_contains($value, '..')
        ) {
            throw new InvalidValue('A folder name may only contain a-z, 0-9, ".", "_" and "-" and must start with a letter or digit.');
        }

        return new self($value);
    }

    public static function fromLabel(string $label): self
    {
        $slug = self::slug($label);

        if ('' === $slug) {
            throw new InvalidValue('The label contains no characters usable in a folder name.');
        }

        return new self($slug);
    }

    /**
     * Example: "Anna Müller" and "7f3a" become "anna-mueller_7f3a". The short
     * id keeps two sessions of the same person and equal names apart.
     */
    public static function forUploader(string $displayName, string $shortId): self
    {
        if (1 !== preg_match(self::SHORT_ID, $shortId)) {
            throw new InvalidValue('The short id must consist of four lowercase hex digits.');
        }

        $slug = self::slug($displayName);

        return new self(('' === $slug ? self::FALLBACK_UPLOADER : $slug).'_'.$shortId);
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    private static function slug(string $label): string
    {
        $ascii = strtolower(Transliteration::toAscii($label));
        $slug = trim(preg_replace('/[^a-z0-9]+/', '-', $ascii) ?? '', '-');

        return rtrim(substr($slug, 0, self::MAX_LABEL_LENGTH), '-');
    }
}
