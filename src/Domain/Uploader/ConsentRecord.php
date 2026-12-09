<?php

declare(strict_types=1);

namespace Fotokoha\Domain\Uploader;

use Fotokoha\Domain\Event\RightsDeclaration;

/**
 * Proof of what an uploader agreed to and when. It keeps the full wording,
 * so later changes of the event's declaration cannot alter the record.
 */
final readonly class ConsentRecord
{
    private function __construct(
        public \DateTimeImmutable $givenAt,
        public RightsDeclaration $declaration,
    ) {
    }

    public static function to(RightsDeclaration $declaration, \DateTimeImmutable $givenAt): self
    {
        return new self($givenAt, $declaration);
    }
}
