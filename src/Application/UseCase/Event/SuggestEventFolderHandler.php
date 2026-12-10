<?php

declare(strict_types=1);

namespace Fotokoha\Application\UseCase\Event;

use Fotokoha\Application\Port\EventRepository;
use Fotokoha\Domain\Shared\FolderName;
use Fotokoha\Domain\Shared\InvalidValue;

/**
 * Proposes a folder for a new event that no other event uses, built from
 * date and title: "2026-12-05_sommerfest", then "2026-12-05_sommerfest-2".
 */
final readonly class SuggestEventFolderHandler
{
    private const MAX_SLUG_LENGTH = 60;
    private const MAX_ATTEMPTS = 99;

    public function __construct(private EventRepository $events)
    {
    }

    /**
     * @return string|null null when the title is empty or no free name was found
     */
    public function __invoke(\DateTimeImmutable $date, string $title): ?string
    {
        if ('' === trim($title)) {
            return null;
        }

        $base = $date->format('Y-m-d');

        try {
            // A title of characters no folder name can hold leaves the date.
            $base .= '_'.rtrim(substr(FolderName::fromLabel($title)->value, 0, self::MAX_SLUG_LENGTH), '._-');
        } catch (InvalidValue) {
        }

        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; ++$attempt) {
            $candidate = 1 === $attempt ? $base : $base.'-'.$attempt;

            try {
                $folder = FolderName::fromString($candidate);
            } catch (InvalidValue) {
                return null;
            }

            if (null === $this->events->ofFolder($folder)) {
                return $folder->value;
            }
        }

        return null;
    }
}
