<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Unit\Domain\Admin;

use Fotokoha\Domain\Admin\AdminUser;
use Fotokoha\Domain\Admin\AdminUserId;
use Fotokoha\Domain\Admin\EmailAddress;
use Fotokoha\Domain\Shared\InvalidValue;
use PHPUnit\Framework\TestCase;

final class AdminUserTest extends TestCase
{
    private const TOKEN = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    public function testIsRegisteredWithItsSettings(): void
    {
        $admin = self::admin();

        self::assertSame('018f4e2a-7b1c-7d3e-9a4f-00000000ad01', $admin->id()->value);
        self::assertSame('vorstand@verein.example', $admin->email()->value);
        self::assertSame('$argon2id$stored-hash', $admin->passwordHash());
        self::assertTrue($admin->receivesDigest());
    }

    public function testAResetTokenWorksForOneHour(): void
    {
        $admin = self::admin();
        $now = new \DateTimeImmutable('2026-12-06 09:00:00');

        self::assertFalse($admin->acceptsResetToken(self::TOKEN, $now), 'Nothing was requested yet.');

        $admin->allowPasswordReset(self::TOKEN, $now);

        self::assertTrue($admin->acceptsResetToken(self::TOKEN, $now->modify('+59 minutes')));
        self::assertFalse($admin->acceptsResetToken(self::TOKEN, $now->modify('+60 minutes')));
        self::assertFalse($admin->acceptsResetToken(str_repeat('b', 43), $now));
        self::assertEquals($now->modify('+1 hour'), $admin->resetExpiresAt());
    }

    public function testANewPasswordOrANewRequestEndsAPendingReset(): void
    {
        $admin = self::admin();
        $now = new \DateTimeImmutable('2026-12-06 09:00:00');

        $admin->allowPasswordReset(self::TOKEN, $now);
        $admin->allowPasswordReset(str_repeat('b', 43), $now);
        self::assertFalse($admin->acceptsResetToken(self::TOKEN, $now), 'Only the latest link works.');

        $admin->changePasswordHash('$argon2id$new-hash');
        self::assertFalse($admin->acceptsResetToken(str_repeat('b', 43), $now), 'The link works once.');
        self::assertNull($admin->resetExpiresAt());
    }

    public function testAResetTokenMustBeLong(): void
    {
        $this->expectException(InvalidValue::class);

        self::admin()->allowPasswordReset('short', new \DateTimeImmutable());
    }

    public function testCanSwitchTheDigestOffAndOn(): void
    {
        $admin = self::admin();

        $admin->unsubscribeFromDigest();
        self::assertFalse($admin->receivesDigest());

        $admin->subscribeToDigest();
        self::assertTrue($admin->receivesDigest());
    }

    public function testCanChangeEmailAndPasswordHash(): void
    {
        $admin = self::admin();

        $admin->changeEmail(EmailAddress::fromString('kasse@verein.example'));
        $admin->changePasswordHash('$argon2id$new-hash');

        self::assertSame('kasse@verein.example', $admin->email()->value);
        self::assertSame('$argon2id$new-hash', $admin->passwordHash());
    }

    public function testRejectsAnEmptyPasswordHash(): void
    {
        $this->expectException(InvalidValue::class);

        self::admin()->changePasswordHash('');
    }

    private static function admin(): AdminUser
    {
        return AdminUser::register(
            AdminUserId::fromString('018f4e2a-7b1c-7d3e-9a4f-00000000ad01'),
            EmailAddress::fromString('vorstand@verein.example'),
            '$argon2id$stored-hash',
            true,
        );
    }
}
