<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261218000300 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Publish document content versions through library synchronization';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE documents ADD content_version BIGINT DEFAULT NULL');
        $this->addSql(<<<'SQL'
            WITH owners AS (
                SELECT DISTINCT user_id
                FROM document_contents
            ), latest AS (
                SELECT owners.user_id, GREATEST(
                    (SELECT MAX(revision) FROM documents WHERE user_id = owners.user_id),
                    (SELECT revision FROM user_settings WHERE user_id = owners.user_id),
                    (SELECT MAX(revision) FROM pronunciation_rules WHERE user_id = owners.user_id),
                    0
                ) AS revision
                FROM owners
            ), versions AS (
                SELECT document.user_id, document.id,
                    latest.revision + ROW_NUMBER() OVER (PARTITION BY document.user_id ORDER BY document.revision) AS version
                FROM document_contents AS content
                JOIN documents AS document ON document.user_id = content.user_id AND document.id = content.document_id
                JOIN latest ON latest.user_id = document.user_id
                WHERE document.deleted_at IS NULL
            )
            UPDATE documents AS document
            SET revision = versions.version, content_version = versions.version
            FROM versions
            WHERE document.user_id = versions.user_id AND document.id = versions.id
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE documents DROP content_version');
    }
}
