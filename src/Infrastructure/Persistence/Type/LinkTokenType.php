<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Persistence\Type;

use Fotokoha\Domain\Event\LinkToken;

/**
 * @extends StringValueObjectType<LinkToken>
 */
final class LinkTokenType extends StringValueObjectType
{
    protected function fromString(string $value): LinkToken
    {
        return LinkToken::fromString($value);
    }

    protected function toString(object $value): string
    {
        return $value->value;
    }

    protected function valueObjectClass(): string
    {
        return LinkToken::class;
    }

    protected function length(): int
    {
        return 64;
    }
}
