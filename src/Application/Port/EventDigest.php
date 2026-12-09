<?php

declare(strict_types=1);

namespace Fotokoha\Application\Port;

use Fotokoha\Domain\Shared\ByteSize;

final readonly class EventDigest
{
    public function __construct(
        public string $eventTitle,
        public int $newUploaders,
        public int $newFiles,
        public ByteSize $newBytes,
        public ByteSize $storedBytes,
        public \DateTimeImmutable $validUntil,
        public bool $acceptingUploads,
    ) {
    }
}
