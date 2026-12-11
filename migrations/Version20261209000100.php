<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261209000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Keep only the current refresh token hash on each session';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform, 'PostgreSQL is required.');
        $this->addSql('ALTER TABLE auth_sessions ADD refresh_token_hash CHAR(64) DEFAULT NULL');
        $this->addSql('WITH current_tokens AS (
            SELECT DISTINCT ON (session_id) session_id, token_hash, expires_at
            FROM auth_refresh_tokens
            WHERE used_at IS NULL
            ORDER BY session_id, expires_at DESC, token_hash
        )
        UPDATE auth_sessions session
        SET refresh_token_hash = token.token_hash, expires_at = LEAST(session.expires_at, token.expires_at)
        FROM current_tokens token WHERE session.id = token.session_id');
        $this->addSql('ALTER TABLE auth_sessions ADD CONSTRAINT auth_sessions_refresh_token_hash_key UNIQUE (refresh_token_hash)');
        $this->addSql('DROP TABLE auth_refresh_tokens');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('CREATE TABLE auth_refresh_tokens (token_hash CHAR(64) PRIMARY KEY, session_id UUID NOT NULL REFERENCES auth_sessions(id) ON DELETE CASCADE, expires_at BIGINT NOT NULL, used_at BIGINT DEFAULT NULL)');
        $this->addSql('CREATE INDEX auth_refresh_tokens_session ON auth_refresh_tokens (session_id)');
        $this->addSql('INSERT INTO auth_refresh_tokens (token_hash, session_id, expires_at)
            SELECT refresh_token_hash, id, expires_at FROM auth_sessions WHERE refresh_token_hash IS NOT NULL');
        $this->addSql('ALTER TABLE auth_sessions DROP CONSTRAINT auth_sessions_refresh_token_hash_key');
        $this->addSql('ALTER TABLE auth_sessions DROP COLUMN refresh_token_hash');
    }
}
