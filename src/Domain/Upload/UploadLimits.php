<?php

declare(strict_types=1);

namespace Fotokoha\Domain\Upload;

use Fotokoha\Domain\Shared\ByteSize;
use Fotokoha\Domain\Shared\StorageLimit;

/**
 * The fixed limits of version 1. The limit per event is set by the admin
 * and lives on the event.
 */
final class UploadLimits
{
    private const GIBIBYTES_PER_FILE = 2;
    private const GIBIBYTES_PER_SESSION = 10;

    public static function perFile(): StorageLimit
    {
        return StorageLimit::of(ByteSize::fromGibibytes(self::GIBIBYTES_PER_FILE));
    }

    public static function perSession(): StorageLimit
    {
        return StorageLimit::of(ByteSize::fromGibibytes(self::GIBIBYTES_PER_SESSION));
    }
}
