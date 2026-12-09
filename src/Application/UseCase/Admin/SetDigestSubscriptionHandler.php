<?php

declare(strict_types=1);

namespace Fotokoha\Application\UseCase\Admin;

use Fotokoha\Application\Exception\NotFound;
use Fotokoha\Application\Port\AdminRepository;
use Fotokoha\Domain\Admin\AdminUserId;

final readonly class SetDigestSubscriptionHandler
{
    public function __construct(private AdminRepository $admins)
    {
    }

    public function __invoke(SetDigestSubscription $command): void
    {
        $admin = $this->admins->ofId(AdminUserId::fromString($command->adminId)) ?? throw NotFound::admin();

        if ($command->subscribed) {
            $admin->subscribeToDigest();
        } else {
            $admin->unsubscribeFromDigest();
        }

        $this->admins->save($admin);
    }
}
