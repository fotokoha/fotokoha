<?php

declare(strict_types=1);

namespace Fotokoha\Application\Exception;

final class Conflict extends ApplicationError
{
    public static function emailInUse(): self
    {
        return new self('An admin with this e-mail address already exists.');
    }

    public static function folderInUse(): self
    {
        return new self('Another event already uses this folder.');
    }

    public static function lastAdmin(): self
    {
        return new self('The last admin cannot be removed.');
    }

    public static function storageNotWritable(): self
    {
        return new self('The storage target cannot be written to.');
    }

    public static function eventStillOpen(): self
    {
        return new self('An event that still accepts uploads cannot be deleted.');
    }

    public static function filesWaiting(): self
    {
        return new self('Files of this record are still waiting in the storage target.');
    }

    public static function offsetMismatch(int $expected): self
    {
        return new self(\sprintf('The upload continues at byte %d.', $expected));
    }

    public static function sizeMismatch(): self
    {
        return new self('The received data does not match the announced size.');
    }

    public static function noFreeFolderName(): self
    {
        return new self('No free folder name could be found for the uploader.');
    }
}
