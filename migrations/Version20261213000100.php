<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261213000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store per-user library metadata and synchronization revisions';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE documents (user_id UUID NOT NULL, id UUID NOT NULL, fields JSONB NOT NULL, field_updated_at JSONB NOT NULL, updated_at BIGINT NOT NULL, deleted_at BIGINT DEFAULT NULL, revision BIGINT NOT NULL, PRIMARY KEY (user_id, id))');
        $this->addSql('CREATE UNIQUE INDEX documents_user_revision ON documents (user_id, revision)');
        $this->addSql('ALTER TABLE documents ADD CONSTRAINT documents_user_fk FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE documents');
    }
}
