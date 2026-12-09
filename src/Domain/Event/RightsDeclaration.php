<?php

declare(strict_types=1);

namespace Fotokoha\Domain\Event;

use Fotokoha\Domain\Shared\InvalidValue;

/**
 * The text uploaders must agree to. Every change of the text raises the
 * version, so a consent always refers to one exact wording.
 */
final readonly class RightsDeclaration
{
    private const MAX_LENGTH = 20000;

    private function __construct(
        public string $text,
        public int $version,
    ) {
    }

    public static function initial(string $text): self
    {
        return new self(self::normalized($text), 1);
    }

    public static function restore(string $text, int $version): self
    {
        if ($version < 1) {
            throw new InvalidValue('A rights declaration version starts at 1.');
        }

        return new self(self::normalized($text), $version);
    }

    public function revised(string $text): self
    {
        $normalized = self::normalized($text);

        return $normalized === $this->text ? $this : new self($normalized, $this->version + 1);
    }

    private static function normalized(string $text): string
    {
        $trimmed = trim($text);

        if ('' === $trimmed) {
            throw new InvalidValue('The rights declaration must not be empty.');
        }

        if (mb_strlen($trimmed) > self::MAX_LENGTH) {
            throw new InvalidValue(\sprintf('The rights declaration may have at most %d characters.', self::MAX_LENGTH));
        }

        return $trimmed;
    }
}
