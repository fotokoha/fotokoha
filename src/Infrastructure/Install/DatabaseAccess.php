<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Install;

use Doctrine\DBAL\DriverManager;

/**
 * The database access the installing admin typed in.
 */
final readonly class DatabaseAccess
{
    public function __construct(
        public string $host,
        public int $port,
        public string $name,
        public string $user,
        #[\SensitiveParameter]
        public string $password,
    ) {
    }

    /**
     * Tries to connect.
     *
     * @return string|null what the database server answered when it refused, null when it worked
     */
    public function failure(): ?string
    {
        try {
            $connection = DriverManager::getConnection([
                'driver' => 'pdo_mysql',
                'host' => $this->host,
                'port' => $this->port,
                'dbname' => $this->name,
                'user' => $this->user,
                'password' => $this->password,
                'charset' => 'utf8mb4',
            ]);
            $connection->executeQuery('SELECT 1');
            $connection->close();

            return null;
        } catch (\Throwable $error) {
            return $error->getMessage();
        }
    }

    /**
     * Without a server version: Doctrine then asks the server itself, and
     * the installation survives the hoster upgrading the database.
     */
    public function url(): string
    {
        return \sprintf(
            'mysql://%s:%s@%s:%d/%s?charset=utf8mb4',
            rawurlencode($this->user),
            rawurlencode($this->password),
            $this->host,
            $this->port,
            rawurlencode($this->name),
        );
    }
}
