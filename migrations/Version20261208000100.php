<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261208000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Email login challenges, users, rotating sessions and encrypted mail queue';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform, 'PostgreSQL is required.');
        $this->addSql('CREATE TABLE users (id UUID PRIMARY KEY, email VARCHAR(254) NOT NULL UNIQUE, created_at BIGINT NOT NULL)');
        $this->addSql('CREATE TABLE email_login_challenges (id UUID PRIMARY KEY, email VARCHAR(254) NOT NULL UNIQUE, code_hash CHAR(64) NOT NULL, expires_at BIGINT NOT NULL, attempts INT NOT NULL DEFAULT 0, consumed_at BIGINT DEFAULT NULL)');
        $this->addSql('CREATE INDEX email_login_challenges_expiry ON email_login_challenges (expires_at)');
        $this->addSql('CREATE TABLE auth_sessions (id UUID PRIMARY KEY, user_id UUID NOT NULL REFERENCES users(id) ON DELETE CASCADE, expires_at BIGINT NOT NULL, revoked_at BIGINT DEFAULT NULL, created_at BIGINT NOT NULL)');
        $this->addSql('CREATE INDEX auth_sessions_user ON auth_sessions (user_id)');
        $this->addSql('CREATE INDEX auth_sessions_expiry ON auth_sessions (expires_at)');
        $this->addSql('CREATE TABLE auth_refresh_tokens (token_hash CHAR(64) PRIMARY KEY, session_id UUID NOT NULL REFERENCES auth_sessions(id) ON DELETE CASCADE, expires_at BIGINT NOT NULL, used_at BIGINT DEFAULT NULL)');
        $this->addSql('CREATE INDEX auth_refresh_tokens_session ON auth_refresh_tokens (session_id)');
        $this->addSql('CREATE TABLE auth_rate_limits (bucket CHAR(64) PRIMARY KEY, hits INT NOT NULL, expires_at BIGINT NOT NULL)');
        $this->addSql('CREATE INDEX auth_rate_limits_expiry ON auth_rate_limits (expires_at)');
        $this->addSql('CREATE TABLE messenger_messages (id BIGSERIAL PRIMARY KEY, body TEXT NOT NULL, headers TEXT NOT NULL, queue_name VARCHAR(190) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, available_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, delivered_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL)');
        $this->addSql('CREATE INDEX messenger_queue ON messenger_messages (queue_name, available_at, delivered_at, id)');
    }

    public function down(Schema $schema): void
    {
        foreach (['messenger_messages', 'auth_rate_limits', 'auth_refresh_tokens', 'auth_sessions', 'email_login_challenges', 'users'] as $table) {
            $this->addSql('DROP TABLE '.$table);
        }
    }
}
