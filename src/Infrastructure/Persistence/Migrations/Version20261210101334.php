<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Persistence\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261210101334 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Password reset by mail: token hash and its end for admin accounts.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE admin_users ADD reset_token_hash VARCHAR(64) CHARACTER SET ascii DEFAULT NULL COLLATE `ascii_bin`, ADD reset_expires_at DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE admin_users DROP reset_token_hash, DROP reset_expires_at');
    }
}
