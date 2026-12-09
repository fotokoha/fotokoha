<?php

declare(strict_types=1);

namespace Fotokoha\Domain\Shared;

final class LimitExceeded extends RuleViolation
{
    private function __construct(
        public readonly LimitScope $scope,
        public readonly StorageLimit $limit,
    ) {
        parent::__construct(\sprintf(
            'The %s limit of %d bytes would be exceeded.',
            $scope->value,
            $limit->maximum->bytes,
        ));
    }

    public static function of(LimitScope $scope, StorageLimit $limit): self
    {
        return new self($scope, $limit);
    }
}
