<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store the current Sync subscription for each account';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE sync_subscriptions (
            user_id UUID PRIMARY KEY REFERENCES users (id) ON DELETE CASCADE,
            starts_at BIGINT NOT NULL,
            expires_at BIGINT NOT NULL,
            canceled_at BIGINT DEFAULT NULL,
            revoked_at BIGINT DEFAULT NULL,
            CHECK (expires_at > starts_at)
        )');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE sync_subscriptions');
    }
}
