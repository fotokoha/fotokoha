<?php

declare(strict_types=1);

namespace Fotokoha\Application\UseCase\Maintenance;

/**
 * Covers uploads after $from up to and including $until.
 */
final readonly class SendDigest
{
    public function __construct(
        public \DateTimeImmutable $from,
        public \DateTimeImmutable $until,
    ) {
    }
}
