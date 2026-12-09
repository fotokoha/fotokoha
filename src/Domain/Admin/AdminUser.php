<?php

declare(strict_types=1);

namespace Fotokoha\Domain\Admin;

use Fotokoha\Domain\Shared\InvalidValue;

final class AdminUser
{
    private function __construct(
        private readonly AdminUserId $id,
        private EmailAddress $email,
        private string $passwordHash,
        private bool $receivesDigest,
    ) {
    }

    /**
     * @param string $passwordHash the hash, never the password itself; hashing happens outside the domain
     */
    public static function register(
        AdminUserId $id,
        EmailAddress $email,
        string $passwordHash,
        bool $receivesDigest,
    ): self {
        return new self($id, $email, self::validHash($passwordHash), $receivesDigest);
    }

    public function changeEmail(EmailAddress $email): void
    {
        $this->email = $email;
    }

    public function changePasswordHash(string $passwordHash): void
    {
        $this->passwordHash = self::validHash($passwordHash);
    }

    public function subscribeToDigest(): void
    {
        $this->receivesDigest = true;
    }

    public function unsubscribeFromDigest(): void
    {
        $this->receivesDigest = false;
    }

    public function id(): AdminUserId
    {
        return $this->id;
    }

    public function email(): EmailAddress
    {
        return $this->email;
    }

    public function passwordHash(): string
    {
        return $this->passwordHash;
    }

    public function receivesDigest(): bool
    {
        return $this->receivesDigest;
    }

    private static function validHash(string $passwordHash): string
    {
        if ('' === $passwordHash) {
            throw new InvalidValue('A password hash must not be empty.');
        }

        return $passwordHash;
    }
}
