<?php

declare(strict_types=1);

namespace Fotokoha\Application\Exception;

final class FileRejected extends ApplicationError
{
    public static function notAnAcceptedMediaFile(): self
    {
        return new self('The file is not an accepted image or video.');
    }
}
