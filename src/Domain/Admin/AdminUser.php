<?php

declare(strict_types=1);

namespace Fotokoha\Domain\Admin;

use Fotokoha\Domain\Shared\InvalidValue;

class AdminUser
{
    private const RESET_VALID_FOR = 'PT1H';
    private const MIN_RESET_TOKEN_LENGTH = 43;

    private function __construct(
        private readonly AdminUserId $id,
        private EmailAddress $email,
        private string $passwordHash,
        private bool $receivesDigest,
        private ?string $resetTokenHash = null,
        private ?\DateTimeImmutable $resetExpiresAt = null,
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

    /**
     * A new password also ends a pending reset: the link from the mail
     * works once.
     */
    public function changePasswordHash(string $passwordHash): void
    {
        $this->passwordHash = self::validHash($passwordHash);
        $this->resetTokenHash = null;
        $this->resetExpiresAt = null;
    }

    /**
     * Lets whoever holds the token set a new password for one hour. Only
     * the hash of the token is kept. An earlier token stops working.
     *
     * @param string $token random with at least 256 bits, created outside the domain
     */
    public function allowPasswordReset(#[\SensitiveParameter] string $token, \DateTimeImmutable $now): void
    {
        $this->resetTokenHash = self::hashOfResetToken($token);
        $this->resetExpiresAt = $now->add(new \DateInterval(self::RESET_VALID_FOR));
    }

    public function acceptsResetToken(#[\SensitiveParameter] string $token, \DateTimeImmutable $now): bool
    {
        return null !== $this->resetTokenHash
            && null !== $this->resetExpiresAt
            && $now < $this->resetExpiresAt
            && hash_equals($this->resetTokenHash, hash('sha256', $token));
    }

    public function resetExpiresAt(): ?\DateTimeImmutable
    {
        return $this->resetExpiresAt;
    }

    /**
     * The token is random with 256 bits, which makes a fast hash sufficient.
     */
    public static function hashOfResetToken(#[\SensitiveParameter] string $token): string
    {
        if (\strlen($token) < self::MIN_RESET_TOKEN_LENGTH) {
            throw new InvalidValue('A reset token must carry at least 256 bits.');
        }

        return hash('sha256', $token);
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
