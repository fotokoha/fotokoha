<?php

declare(strict_types=1);

namespace Fotokoha\Domain\Shared;

final readonly class ByteSize
{
    private const MEBIBYTE = 1024 ** 2;
    private const GIBIBYTE = 1024 ** 3;

    private function __construct(public int $bytes)
    {
    }

    public static function fromBytes(int $bytes): self
    {
        if ($bytes < 0) {
            throw new InvalidValue('A size cannot be negative.');
        }

        return new self($bytes);
    }

    public static function fromMebibytes(int $mebibytes): self
    {
        return self::fromBytes($mebibytes * self::MEBIBYTE);
    }

    public static function fromGibibytes(int $gibibytes): self
    {
        return self::fromBytes($gibibytes * self::GIBIBYTE);
    }

    public static function zero(): self
    {
        return new self(0);
    }

    public function plus(self $other): self
    {
        return new self($this->bytes + $other->bytes);
    }

    public function isGreaterThan(self $other): bool
    {
        return $this->bytes > $other->bytes;
    }

    public function isZero(): bool
    {
        return 0 === $this->bytes;
    }

    public function equals(self $other): bool
    {
        return $this->bytes === $other->bytes;
    }
}
