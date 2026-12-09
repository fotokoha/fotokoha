<?php

declare(strict_types=1);

namespace Fotokoha\Domain\Upload;

use Fotokoha\Domain\Shared\RuleViolation;

final class IllegalFileTransition extends RuleViolation
{
    public static function between(FileStatus $from, FileStatus $to): self
    {
        return new self(\sprintf('A file cannot change from "%s" to "%s".', $from->value, $to->value));
    }
}
