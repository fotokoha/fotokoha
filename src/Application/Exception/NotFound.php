<?php

declare(strict_types=1);

namespace Fotokoha\Application\Exception;

/**
 * Also thrown when something exists but does not belong to the caller, so
 * that foreign ids and tokens cannot be probed.
 */
final class NotFound extends ApplicationError
{
    public static function event(): self
    {
        return new self('Event not found.');
    }

    public static function session(): self
    {
        return new self('Uploader session not found.');
    }

    public static function file(): self
    {
        return new self('File not found.');
    }

    public static function upload(): self
    {
        return new self('Upload not found.');
    }

    public static function admin(): self
    {
        return new self('Admin not found.');
    }
}
