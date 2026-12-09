<?php

declare(strict_types=1);

namespace Fotokoha\Domain\Uploader;

use Fotokoha\Domain\Shared\InvalidValue;

/**
 * The name an uploader gives, or the generated one-off name.
 */
final readonly class DisplayName
{
    private const MAX_LENGTH = 80;

    private function __construct(public string $value)
    {
    }

    public static function fromString(string $value): self
    {
        if (!mb_check_encoding($value, 'UTF-8') || 1 === preg_match('/\p{Cc}/u', $value)) {
            throw new InvalidValue('A name must not contain control characters.');
        }

        $collapsed = trim(preg_replace('/\s+/u', ' ', $value) ?? '');

        if ('' === $collapsed || mb_strlen($collapsed) > self::MAX_LENGTH) {
            throw new InvalidValue(\sprintf('A name needs 1 to %d characters.', self::MAX_LENGTH));
        }

        return new self($collapsed);
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }
}
