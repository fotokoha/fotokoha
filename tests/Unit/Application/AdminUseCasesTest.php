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

    private function register(string $email, string $password = 'correct horse battery'): AdminUserId
    {
        return (new RegisterAdminHandler($this->admins, $this->hasher, $this->ids))(new RegisterAdmin($email, $password));
    }
}
