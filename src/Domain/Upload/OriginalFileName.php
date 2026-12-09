<?php

declare(strict_types=1);

namespace Fotokoha\Domain\Upload;

use Fotokoha\Domain\Shared\InvalidValue;

/**
 * The file name as the uploader's device sent it. Untrusted text: it is
 * shown and listed, but never used as a path.
 */
final readonly class OriginalFileName
{
    private const MAX_LENGTH = 255;

    private function __construct(public string $value)
    {
    }

    public static function fromString(string $value): self
    {
        if (!mb_check_encoding($value, 'UTF-8')) {
            throw new InvalidValue('A file name must be valid UTF-8.');
        }

        $cleaned = trim(preg_replace('/\p{Cc}+/u', ' ', $value) ?? '');

        if ('' === $cleaned || mb_strlen($cleaned) > self::MAX_LENGTH) {
            throw new InvalidValue(\sprintf('A file name needs 1 to %d characters.', self::MAX_LENGTH));
        }

        return new self($cleaned);
    }
}
