<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Http;

use Fotokoha\Application\Exception\ApplicationError;
use Fotokoha\Application\Exception\Conflict;
use Fotokoha\Application\Exception\ConsentRequired;
use Fotokoha\Application\Exception\WeakPassword;
use Fotokoha\Domain\Event\EventIsClosed;
use Fotokoha\Domain\Shared\InvalidValue;
use Fotokoha\Domain\Shared\RuleViolation;

/**
 * Chooses the translation key that tells a user what went wrong. The
 * exception messages themselves are for developers and logs.
 */
final class UserMessage
{
    public static function keyFor(InvalidValue|RuleViolation|ApplicationError $error): string
    {
        return match (true) {
            $error instanceof Conflict => match ($error->getMessage()) {
                Conflict::folderInUse()->getMessage() => 'error.folder_in_use',
                Conflict::emailInUse()->getMessage() => 'error.email_in_use',
                Conflict::lastAdmin()->getMessage() => 'error.last_admin',
                Conflict::storageNotWritable()->getMessage() => 'error.storage_not_writable',
                Conflict::eventStillOpen()->getMessage() => 'error.event_still_open',
                Conflict::filesWaiting()->getMessage() => 'error.files_waiting',
                default => 'error.generic',
            },
            $error instanceof WeakPassword => 'error.weak_password',
            $error instanceof ConsentRequired => 'error.consent_required',
            $error instanceof EventIsClosed => 'error.event_closed',
            $error instanceof InvalidValue => 'error.invalid_input',
            default => 'error.generic',
        };
    }
}
