<?php

declare(strict_types=1);

namespace Fotokoha\Domain\Shared;

final readonly class StorageLimit
{
    private function __construct(public ByteSize $maximum)
    {
    }

    public static function of(ByteSize $maximum): self
    {
        if ($maximum->isZero()) {
            throw new InvalidValue('A storage limit must be greater than zero.');
        }

        return new self($maximum);
    }

    public function allows(ByteSize $used, ByteSize $additional): bool
    {
        return !$used->plus($additional)->isGreaterThan($this->maximum);
    }

    public function remainingAfter(ByteSize $used): ByteSize
    {
        return ByteSize::fromBytes(max(0, $this->maximum->bytes - $used->bytes));
    }

    public function equals(self $other): bool
    {
        return $this->maximum->equals($other->maximum);
    }
}
