<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Persistence\Type;

use Fotokoha\Domain\Admin\AdminUserId;

/**
 * @extends StringValueObjectType<AdminUserId>
 */
final class AdminUserIdType extends StringValueObjectType
{
    protected function fromString(string $value): AdminUserId
    {
        return AdminUserId::fromString($value);
    }

    protected function toString(object $value): string
    {
        return $value->value;
    }

    protected function valueObjectClass(): string
    {
        return AdminUserId::class;
    }

    protected function length(): int
    {
        return 36;
    }
}
