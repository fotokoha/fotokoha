<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Unit\Application;

use Fotokoha\Application\Port\DailyDigest;
use Fotokoha\Application\Upload\PendingUploadId;
use Fotokoha\Application\UseCase\Admin\RegisterAdmin;
use Fotokoha\Application\UseCase\Admin\RegisterAdminHandler;
use Fotokoha\Application\UseCase\Maintenance\CleanUpStaleUploadsHandler;
use Fotokoha\Application\UseCase\Maintenance\RunDueTasksHandler;
use Fotokoha\Application\UseCase\Maintenance\SendDigest;
use Fotokoha\Application\UseCase\Maintenance\SendDigestHandler;

final class MaintenanceUseCasesTest extends ApplicationTestCase
{
    private const COVERED_UNTIL = 'digest.covered_until';

    public function testRemovesUnfinishedUploadsAfterTwentyFourHours(): void
    {
        $anna = $this->startSession($this->createEvent());
        $old = $this->beginUpload($anna, 'old.jpg', 10);
        $this->appendChunk($anna, $old, 0, 'abcd');
        $this->clock->advance('PT23H');
        $recent = $this->beginUpload($anna, 'recent.jpg', 10);

        self::assertSame(0, $this->cleanUpHandler()());

        $this->clock->advance('PT1H1S');

        self::assertSame(1, $this->cleanUpHandler()());
        self::assertFalse($this->chunks->holds(PendingUploadId::fromString($old)));
        self::assertTrue($this->chunks->holds(PendingUploadId::fromString($recent)));
        self::assertCount(1, $this->pendingUploads->all());
    }

    public function testTheDigestSummarisesTheUploadsOfThePeriodPerEvent(): void
    {
        $this->registerAdmin('vorstand@verein.example');
        $summer = $this->createEvent('2026-12-05_sommerfest');
        $this->createEvent('2026-12-12_weihnachtsfeier', title: 'Weihnachtsfeier');

        $this->clock->set('2026-12-06 20:00');
        $early = $this->startSession($summer, 'Early');
        $this->upload($early, 'yesterday.jpg', '1234567');

        $this->clock->set('2026-12-07 10:00');
        $anna = $this->startSession($summer, 'Anna');
        $this->upload($anna, 'a.jpg', '12345');
        $this->upload($early, 'b.jpg', '123');

        $sent = $this->sendDigest('2026-12-06 22:00', '2026-12-07 22:00');

        self::assertSame(1, $sent);
        $mail = $this->mailer->sent()[0];
        self::assertSame('vorstand@verein.example', $mail['recipient']);
        self::assertEquals($this->at('2026-12-06 22:00'), $mail['digest']->from);
        self::assertEquals($this->at('2026-12-07 22:00'), $mail['digest']->until);
        self::assertCount(1, $mail['digest']->events);

        $digest = $mail['digest']->events[0];
        self::assertSame('Sommerfest', $digest->eventTitle);
        self::assertSame(1, $digest->newUploaders);
        self::assertSame(2, $digest->newFiles);
        self::assertSame(8, $digest->newBytes->bytes);
        self::assertSame(15, $digest->storedBytes->bytes);
        self::assertEquals($this->at('2026-12-23 23:59'), $digest->validUntil);
        self::assertTrue($digest->acceptingUploads);
    }

    public function testNoDigestGoesOutWithoutUploads(): void
    {
        $this->registerAdmin('vorstand@verein.example');
        $this->startSession($this->createEvent());

        self::assertSame(0, $this->sendDigest('2026-12-05 22:00', '2026-12-06 22:00'));
        self::assertSame([], $this->mailer->sent());
    }

    public function testOnlySubscribedAdminsReceiveTheDigest(): void
    {
        $this->registerAdmin('vorstand@verein.example');
        $this->registerAdmin('kasse@verein.example', receivesDigest: false);
        $this->registerAdmin('jugend@verein.example');
        $this->upload($this->startSession($this->createEvent()), 'a.jpg');

        self::assertSame(2, $this->sendDigest('2026-12-05 22:00', '2026-12-06 22:00'));
        self::assertSame(
            ['vorstand@verein.example', 'jugend@verein.example'],
            array_column($this->mailer->sent(), 'recipient'),
        );
    }

    public function testDueTasksSendTheDigestOnceAfterTenInTheEvening(): void
    {
        $this->registerAdmin('vorstand@verein.example');
        $anna = $this->startSession($this->createEvent());
        $this->state->set(self::COVERED_UNTIL, $this->at('2026-12-05 22:00')->format(\DATE_ATOM));

        $this->clock->set('2026-12-06 15:00');
        $this->upload($anna, 'a.jpg');

        $this->clock->set('2026-12-06 21:59');
        $this->runDueTasks();
        self::assertSame([], $this->mailer->sent());

        $this->clock->set('2026-12-06 22:00');
        $this->runDueTasks();
        $this->clock->set('2026-12-06 22:05');
        $this->runDueTasks();
        $this->clock->set('2026-12-07 08:00');
        $this->runDueTasks();

        self::assertCount(1, $this->mailer->sent());
        self::assertEquals($this->at('2026-12-06 22:00'), $this->digest(0)->until);
    }

    public function testWithoutCronTheDigestComesLateButSkipsNothing(): void
    {
        $this->registerAdmin('vorstand@verein.example');
        $anna = $this->startSession($this->createEvent());
        $this->state->set(self::COVERED_UNTIL, $this->at('2026-12-05 22:00')->format(\DATE_ATOM));

        $this->clock->set('2026-12-06 15:00');
        $this->upload($anna, 'sunday.jpg');
        $this->clock->set('2026-12-07 23:30');
        $this->upload($anna, 'late-monday.jpg');

        // Nobody opens a page until Tuesday morning.
        $this->clock->set('2026-12-08 07:00');
        $this->runDueTasks();

        self::assertCount(1, $this->mailer->sent());
        self::assertEquals($this->at('2026-12-05 22:00'), $this->digest(0)->from);
        self::assertEquals($this->at('2026-12-07 22:00'), $this->digest(0)->until);
        self::assertSame(1, $this->digest(0)->events[0]->newFiles);

        $this->clock->set('2026-12-08 22:10');
        $this->runDueTasks();

        self::assertCount(2, $this->mailer->sent());
        self::assertEquals($this->at('2026-12-07 22:00'), $this->digest(1)->from);
        self::assertSame(1, $this->digest(1)->events[0]->newFiles);
    }

    public function testTheVeryFirstDigestCoversTheLastTwentyFourHours(): void
    {
        $this->registerAdmin('vorstand@verein.example');
        $this->upload($this->startSession($this->createEvent()), 'a.jpg');

        $this->clock->set('2026-12-06 22:30');
        $this->runDueTasks();

        self::assertCount(1, $this->mailer->sent());
        self::assertEquals($this->at('2026-12-05 22:00'), $this->digest(0)->from);
        self::assertEquals($this->at('2026-12-06 22:00'), $this->digest(0)->until);
    }

    public function testTheDigestHourFollowsTheConfiguredTimezone(): void
    {
        $this->registerAdmin('vorstand@verein.example');
        $this->upload($this->startSession($this->createEvent()), 'a.jpg');

        // 22:30 in Berlin is 21:30 UTC: for a UTC installation today's
        // digest is not due yet, and yesterday's period has no uploads.
        $this->clock->set('2026-12-06 22:30');
        $this->runDueTasks(timezone: 'UTC');

        self::assertSame([], $this->mailer->sent());

        $this->runDueTasks(timezone: 'Europe/Berlin');

        self::assertCount(1, $this->mailer->sent());
        self::assertEquals($this->at('2026-12-06 22:00'), $this->digest(0)->until);
    }

    public function testDueTasksAlsoCleanUpStaleUploads(): void
    {
        $anna = $this->startSession($this->createEvent());
        $this->beginUpload($anna, 'old.jpg', 10);
        $this->clock->advance('P2D');

        $this->runDueTasks();

        self::assertSame([], $this->pendingUploads->all());
    }

    public function testAnUnreadableStateIsTreatedLikeAFirstRun(): void
    {
        $this->registerAdmin('vorstand@verein.example');
        $this->upload($this->startSession($this->createEvent()), 'a.jpg');
        $this->state->set(self::COVERED_UNTIL, 'garbage');

        $this->clock->set('2026-12-06 22:30');
        $this->runDueTasks();

        self::assertCount(1, $this->mailer->sent());
    }

    public function testWorkIsDueFromTheDigestHourUntilItHasRun(): void
    {
        $this->state->set(self::COVERED_UNTIL, $this->at('2026-12-05 22:00')->format(\DATE_ATOM));

        $this->clock->set('2026-12-06 21:59');
        self::assertFalse($this->dueTasksHandler()->isDue());

        $this->clock->set('2026-12-06 22:00');
        self::assertTrue($this->dueTasksHandler()->isDue());

        $this->runDueTasks();

        self::assertFalse($this->dueTasksHandler()->isDue());
        self::assertContains('due-tasks', $this->mutex->keys);
    }

    public function testWorkIsDueOnAFreshInstallation(): void
    {
        self::assertTrue($this->dueTasksHandler()->isDue());
    }

    private function digest(int $index): DailyDigest
    {
        return $this->mailer->sent()[$index]['digest'];
    }

    private function registerAdmin(string $email, bool $receivesDigest = true): void
    {
        (new RegisterAdminHandler($this->admins, $this->hasher, $this->ids))(
            new RegisterAdmin($email, 'correct horse battery', $receivesDigest),
        );
    }

    private function cleanUpHandler(): CleanUpStaleUploadsHandler
    {
        return new CleanUpStaleUploadsHandler($this->pendingUploads, $this->chunks, $this->clock);
    }

    private function sendDigestHandler(): SendDigestHandler
    {
        return new SendDigestHandler($this->events, $this->sessions, $this->files, $this->admins, $this->mailer);
    }

    private function sendDigest(string $from, string $until): int
    {
        return ($this->sendDigestHandler())(new SendDigest($this->at($from), $this->at($until)));
    }

    private function runDueTasks(string $timezone = 'Europe/Berlin'): void
    {
        $this->dueTasksHandler($timezone)();
    }

    private function dueTasksHandler(string $timezone = 'Europe/Berlin'): RunDueTasksHandler
    {
        return new RunDueTasksHandler(
            $this->clock,
            $this->state,
            $this->sendDigestHandler(),
            $this->cleanUpHandler(),
            $this->mutex,
            $timezone,
        );
    }
}
