<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the inbox queue for links shared with TextLector';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE inbox_links (
            id UUID NOT NULL PRIMARY KEY,
            user_id UUID NOT NULL REFERENCES users (id) ON DELETE CASCADE,
            url VARCHAR(2048) NOT NULL,
            title VARCHAR(500) DEFAULT NULL,
            created_at BIGINT NOT NULL
        )');
        $this->addSql('CREATE INDEX inbox_links_user_created_idx ON inbox_links (user_id, created_at, id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE inbox_links');
    }
}
