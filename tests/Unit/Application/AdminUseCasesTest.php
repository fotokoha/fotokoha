<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Unit\Application;

use Fotokoha\Application\Exception\Conflict;
use Fotokoha\Application\Exception\NotFound;
use Fotokoha\Application\Exception\WeakPassword;
use Fotokoha\Application\UseCase\Admin\ChangeAdminPassword;
use Fotokoha\Application\UseCase\Admin\ChangeAdminPasswordHandler;
use Fotokoha\Application\UseCase\Admin\RegisterAdmin;
use Fotokoha\Application\UseCase\Admin\RegisterAdminHandler;
use Fotokoha\Application\UseCase\Admin\RemoveAdmin;
use Fotokoha\Application\UseCase\Admin\RemoveAdminHandler;
use Fotokoha\Application\UseCase\Admin\RequestPasswordReset;
use Fotokoha\Application\UseCase\Admin\RequestPasswordResetHandler;
use Fotokoha\Application\UseCase\Admin\ResetPassword;
use Fotokoha\Application\UseCase\Admin\ResetPasswordHandler;
use Fotokoha\Application\UseCase\Admin\SetDigestSubscription;
use Fotokoha\Application\UseCase\Admin\SetDigestSubscriptionHandler;
use Fotokoha\Domain\Admin\AdminUserId;
use Fotokoha\Domain\Shared\InvalidValue;

final class AdminUseCasesTest extends ApplicationTestCase
{
    private const UNKNOWN_ID = '99999999-0000-4000-8000-000000000000';

    public function testRegistersAnAdminWithAHashedPassword(): void
    {
        $id = $this->register('Vorstand@Verein.example', 'correct horse battery');

        $admin = $this->admins->ofId($id);

        self::assertNotNull($admin);
        self::assertSame('vorstand@verein.example', $admin->email()->value);
        self::assertSame('hashed:correct horse battery', $admin->passwordHash());
        self::assertTrue($admin->receivesDigest());
    }

    public function testAnEmailAddressCanOnlyBeUsedOnce(): void
    {
        $this->register('vorstand@verein.example');

        $this->expectExceptionObject(Conflict::emailInUse());

        $this->register('VORSTAND@verein.example');
    }

    public function testRejectsAShortPassword(): void
    {
        $this->expectException(WeakPassword::class);

        $this->register('vorstand@verein.example', 'elf-zeichen');
    }

    public function testRejectsAnInvalidEmailAddress(): void
    {
        $this->expectException(InvalidValue::class);

        $this->register('not-an-address');
    }

    public function testChangesThePassword(): void
    {
        $id = $this->register('vorstand@verein.example');

        (new ChangeAdminPasswordHandler($this->admins, $this->hasher))(
            new ChangeAdminPassword($id->value, 'a brand new password'),
        );

        self::assertSame('hashed:a brand new password', $this->admins->ofId($id)?->passwordHash());
    }

    public function testANewPasswordMustBeStrongEnoughToo(): void
    {
        $id = $this->register('vorstand@verein.example');

        $this->expectException(WeakPassword::class);

        (new ChangeAdminPasswordHandler($this->admins, $this->hasher))(new ChangeAdminPassword($id->value, 'short'));
    }

    public function testChangingThePasswordOfAnUnknownAdminFails(): void
    {
        $this->expectExceptionObject(NotFound::admin());

        (new ChangeAdminPasswordHandler($this->admins, $this->hasher))(
            new ChangeAdminPassword(self::UNKNOWN_ID, 'a brand new password'),
        );
    }

    public function testSwitchesTheDigestOffAndOn(): void
    {
        $id = $this->register('vorstand@verein.example');
        $admin = $this->admins->ofId($id) ?? throw new \LogicException('The admin was not saved.');
        $handler = new SetDigestSubscriptionHandler($this->admins);

        $handler(new SetDigestSubscription($id->value, false));
        self::assertFalse($admin->receivesDigest());

        $handler(new SetDigestSubscription($id->value, true));
        self::assertTrue($admin->receivesDigest());
    }

    public function testTheDigestOfAnUnknownAdminCannotBeSwitched(): void
    {
        $this->expectExceptionObject(NotFound::admin());

        (new SetDigestSubscriptionHandler($this->admins))(new SetDigestSubscription(self::UNKNOWN_ID, false));
    }

    public function testRemovesAnAdminButNeverTheLastOne(): void
    {
        $first = $this->register('vorstand@verein.example');
        $second = $this->register('kasse@verein.example');
        $handler = new RemoveAdminHandler($this->admins);

        $handler(new RemoveAdmin($second->value));

        self::assertNull($this->admins->ofId($second));

        $this->expectExceptionObject(Conflict::lastAdmin());

        $handler(new RemoveAdmin($first->value));
    }

    public function testRemovingAnUnknownAdminFails(): void
    {
        $this->expectExceptionObject(NotFound::admin());

        (new RemoveAdminHandler($this->admins))(new RemoveAdmin(self::UNKNOWN_ID));
    }

    public function testAForgottenPasswordIsReplacedThroughTheLinkFromTheMail(): void
    {
        $id = $this->register('vorstand@verein.example');

        $this->requestReset('Vorstand@Verein.example');

        $mail = $this->resetMailer->sent()[0];
        self::assertSame('vorstand@verein.example', $mail['recipient']);
        self::assertEquals($this->clock->now()->modify('+1 hour'), $mail['expiresAt']);
        self::assertTrue($this->resetHandler()->accepts($mail['token']));

        $this->resetHandler()(new ResetPassword($mail['token'], 'a brand new password'));

        self::assertSame('hashed:a brand new password', $this->admins->ofId($id)?->passwordHash());
        self::assertFalse($this->resetHandler()->accepts($mail['token']), 'The link works once.');
    }

    public function testAnUnknownOrMalformedAddressGetsNoMailAndNoError(): void
    {
        $this->register('vorstand@verein.example');

        $this->requestReset('fremd@verein.example');
        $this->requestReset('not-an-address');

        self::assertSame([], $this->resetMailer->sent());
    }

    public function testAResetLinkExpiresAfterAnHour(): void
    {
        $this->register('vorstand@verein.example');
        $this->requestReset('vorstand@verein.example');
        $token = $this->resetMailer->sent()[0]['token'];

        $this->clock->advance('PT1H');

        self::assertFalse($this->resetHandler()->accepts($token));
        $this->expectExceptionObject(NotFound::admin());

        $this->resetHandler()(new ResetPassword($token, 'a brand new password'));
    }

    public function testOnlyTheLatestResetLinkWorks(): void
    {
        $this->register('vorstand@verein.example');
        $this->requestReset('vorstand@verein.example');
        $this->requestReset('vorstand@verein.example');
        [$first, $second] = $this->resetMailer->sent();

        self::assertFalse($this->resetHandler()->accepts($first['token']));
        self::assertTrue($this->resetHandler()->accepts($second['token']));
    }

    public function testAnInventedResetTokenIsRefused(): void
    {
        $this->register('vorstand@verein.example');

        self::assertFalse($this->resetHandler()->accepts(str_repeat('x', 43)));
        self::assertFalse($this->resetHandler()->accepts('short'));
    }

    public function testAResetPasswordMustBeStrongEnoughAndKeepsTheLinkUsable(): void
    {
        $this->register('vorstand@verein.example');
        $this->requestReset('vorstand@verein.example');
        $token = $this->resetMailer->sent()[0]['token'];

        try {
            $this->resetHandler()(new ResetPassword($token, 'short'));
            self::fail('A short password was accepted.');
        } catch (WeakPassword) {
        }

        self::assertTrue($this->resetHandler()->accepts($token));
    }

    private function requestReset(string $email): void
    {
        (new RequestPasswordResetHandler($this->admins, $this->tokens, $this->resetMailer, $this->clock))(
            new RequestPasswordReset($email),
        );
    }

    private function resetHandler(): ResetPasswordHandler
    {
        return new ResetPasswordHandler($this->admins, $this->hasher, $this->clock);
    }

    private function register(string $email, string $password = 'correct horse battery'): AdminUserId
    {
        return (new RegisterAdminHandler($this->admins, $this->hasher, $this->ids))(new RegisterAdmin($email, $password));
    }
}
