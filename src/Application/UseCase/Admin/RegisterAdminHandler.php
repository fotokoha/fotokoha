<?php

declare(strict_types=1);

namespace Fotokoha\Application\UseCase\Admin;

use Fotokoha\Application\Exception\Conflict;
use Fotokoha\Application\Exception\WeakPassword;
use Fotokoha\Application\Port\AdminRepository;
use Fotokoha\Application\Port\IdGenerator;
use Fotokoha\Application\Port\PasswordHasher;
use Fotokoha\Domain\Admin\AdminUser;
use Fotokoha\Domain\Admin\AdminUserId;
use Fotokoha\Domain\Admin\EmailAddress;

final readonly class RegisterAdminHandler
{
    public function __construct(
        private AdminRepository $admins,
        private PasswordHasher $hasher,
        private IdGenerator $ids,
    ) {
    }

    public function __invoke(RegisterAdmin $command): AdminUserId
    {
        $email = EmailAddress::fromString($command->email);

        if (null !== $this->admins->ofEmail($email)) {
            throw Conflict::emailInUse();
        }

        if (mb_strlen($command->plainPassword) < WeakPassword::MIN_LENGTH) {
            throw new WeakPassword();
        }

        $admin = AdminUser::register(
            AdminUserId::fromString($this->ids->next()),
            $email,
            $this->hasher->hash($command->plainPassword),
            $command->receivesDigest,
        );
        $this->admins->save($admin);

        return $admin->id();
    }
}
