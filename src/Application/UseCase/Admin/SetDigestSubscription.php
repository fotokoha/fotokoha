<?php

declare(strict_types=1);

namespace Fotokoha\Application\UseCase\Admin;

final readonly class SetDigestSubscription
{
    public function __construct(
        public string $adminId,
        public bool $subscribed,
    ) {
    }
}
