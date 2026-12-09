<?php

declare(strict_types=1);

namespace Fotokoha\Application\UseCase\Maintenance;

use Fotokoha\Application\Port\AdminRepository;
use Fotokoha\Application\Port\DailyDigest;
use Fotokoha\Application\Port\DigestMailer;
use Fotokoha\Application\Port\EventDigest;
use Fotokoha\Application\Port\EventRepository;
use Fotokoha\Application\Port\UploadedFileRepository;
use Fotokoha\Application\Port\UploaderSessionRepository;
use Fotokoha\Domain\Event\Event;
use Fotokoha\Domain\Shared\ByteSize;

final readonly class SendDigestHandler
{
    public function __construct(
        private EventRepository $events,
        private UploaderSessionRepository $sessions,
        private UploadedFileRepository $files,
        private AdminRepository $admins,
        private DigestMailer $mailer,
    ) {
    }

    /**
     * @return int number of mails sent; zero when nothing was uploaded in the period
     */
    public function __invoke(SendDigest $command): int
    {
        $eventDigests = [];

        foreach ($this->events->all() as $event) {
            $eventDigest = $this->digestOf($event, $command);

            if (null !== $eventDigest) {
                $eventDigests[] = $eventDigest;
            }
        }

        if ([] === $eventDigests) {
            return 0;
        }

        $digest = new DailyDigest($command->from, $command->until, $eventDigests);
        $sent = 0;

        foreach ($this->admins->all() as $admin) {
            if ($admin->receivesDigest()) {
                $this->mailer->send($admin->email(), $digest);
                ++$sent;
            }
        }

        return $sent;
    }

    private function digestOf(Event $event, SendDigest $period): ?EventDigest
    {
        $newFiles = 0;
        $newBytes = ByteSize::zero();

        foreach ($this->files->ofEvent($event->id()) as $file) {
            if (self::isWithin($file->uploadedAt(), $period)) {
                ++$newFiles;
                $newBytes = $newBytes->plus($file->size());
            }
        }

        if (0 === $newFiles) {
            return null;
        }

        $newUploaders = 0;

        foreach ($this->sessions->ofEvent($event->id()) as $session) {
            if (self::isWithin($session->startedAt(), $period)) {
                ++$newUploaders;
            }
        }

        return new EventDigest(
            $event->title(),
            $newUploaders,
            $newFiles,
            $newBytes,
            $this->files->storedBytesOfEvent($event->id()),
            $event->validity()->endsAt,
            $event->acceptsUploadsAt($period->until),
        );
    }

    private static function isWithin(\DateTimeImmutable $moment, SendDigest $period): bool
    {
        return $moment > $period->from && $moment <= $period->until;
    }
}
