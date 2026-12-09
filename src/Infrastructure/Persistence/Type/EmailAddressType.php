<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Persistence\Type;

use Fotokoha\Domain\Admin\EmailAddress;

/**
 * @extends StringValueObjectType<EmailAddress>
 */
final class EmailAddressType extends StringValueObjectType
{
    protected function fromString(string $value): EmailAddress
    {
        return EmailAddress::fromString($value);
    }

    protected function toString(object $value): string
    {
        return $value->value;
    }

    protected function valueObjectClass(): string
    {
        return EmailAddress::class;
    }

    protected function length(): int
    {
        return 254;
    }
}
