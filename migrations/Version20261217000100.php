<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261217000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store per-account settings and synchronization revisions';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE user_settings (user_id UUID NOT NULL, fields JSONB NOT NULL, field_updated_at JSONB NOT NULL, revision BIGINT NOT NULL, PRIMARY KEY (user_id))');
        $this->addSql('ALTER TABLE user_settings ADD CONSTRAINT user_settings_user_fk FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE user_settings');
    }
}
