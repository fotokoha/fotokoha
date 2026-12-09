<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Persistence\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Initial schema of version 1.
 */
final class Version20261209000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Initial schema: events, uploader sessions, uploaded files, admins, pending uploads, app state';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE admin_users (email VARCHAR(254) NOT NULL, password_hash VARCHAR(255) NOT NULL, receives_digest TINYINT NOT NULL, id VARCHAR(36) CHARACTER SET ascii NOT NULL COLLATE `ascii_bin`, UNIQUE INDEX uniq_admins_email (email), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE app_state (state_value LONGTEXT NOT NULL, state_key VARCHAR(64) NOT NULL, PRIMARY KEY (state_key)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE events (title VARCHAR(150) NOT NULL, event_date DATE NOT NULL, folder VARCHAR(100) CHARACTER SET ascii NOT NULL COLLATE `ascii_bin`, link_token VARCHAR(64) CHARACTER SET ascii NOT NULL COLLATE `ascii_bin`, status VARCHAR(16) NOT NULL, id VARCHAR(36) CHARACTER SET ascii NOT NULL COLLATE `ascii_bin`, valid_from DATETIME NOT NULL, valid_until DATETIME NOT NULL, total_limit_bytes BIGINT NOT NULL, rights_text LONGTEXT NOT NULL, rights_version INT NOT NULL, UNIQUE INDEX uniq_events_link_token (link_token), UNIQUE INDEX uniq_events_folder (folder), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE pending_uploads (session_id VARCHAR(36) CHARACTER SET ascii NOT NULL COLLATE `ascii_bin`, event_id VARCHAR(36) CHARACTER SET ascii NOT NULL COLLATE `ascii_bin`, original_name VARCHAR(255) NOT NULL, announced_bytes BIGINT NOT NULL, offset_bytes BIGINT NOT NULL, created_at DATETIME NOT NULL, id VARCHAR(36) CHARACTER SET ascii NOT NULL COLLATE `ascii_bin`, INDEX idx_pending_session (session_id), INDEX idx_pending_event (event_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE uploaded_files (session_id VARCHAR(36) CHARACTER SET ascii NOT NULL COLLATE `ascii_bin`, original_name VARCHAR(255) NOT NULL, stored_name VARCHAR(128) CHARACTER SET ascii NOT NULL COLLATE `ascii_bin`, size_bytes BIGINT NOT NULL, media_type VARCHAR(32) NOT NULL, sha256 VARCHAR(64) CHARACTER SET ascii NOT NULL COLLATE `ascii_bin`, uploaded_at DATETIME NOT NULL, status VARCHAR(24) NOT NULL, status_changed_at DATETIME DEFAULT NULL, id VARCHAR(36) CHARACTER SET ascii NOT NULL COLLATE `ascii_bin`, INDEX idx_files_session_status (session_id, status), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE uploader_sessions (event_id VARCHAR(36) CHARACTER SET ascii NOT NULL COLLATE `ascii_bin`, display_name VARCHAR(80) NOT NULL, folder VARCHAR(100) CHARACTER SET ascii NOT NULL COLLATE `ascii_bin`, token_hash VARCHAR(64) CHARACTER SET ascii NOT NULL COLLATE `ascii_bin`, attribution_requested TINYINT NOT NULL, started_at DATETIME NOT NULL, id VARCHAR(36) CHARACTER SET ascii NOT NULL COLLATE `ascii_bin`, consent_given_at DATETIME NOT NULL, consent_rights_text LONGTEXT NOT NULL, consent_rights_version INT NOT NULL, UNIQUE INDEX uniq_sessions_token_hash (token_hash), UNIQUE INDEX uniq_sessions_event_folder (event_id, folder), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE admin_users');
        $this->addSql('DROP TABLE app_state');
        $this->addSql('DROP TABLE events');
        $this->addSql('DROP TABLE pending_uploads');
        $this->addSql('DROP TABLE uploaded_files');
        $this->addSql('DROP TABLE uploader_sessions');
    }
}
