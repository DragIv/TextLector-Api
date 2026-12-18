<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261218000200 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store one encrypted content blob per document';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE document_contents (id UUID NOT NULL, user_id UUID NOT NULL, document_id UUID NOT NULL, bytes BYTEA NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX document_contents_document_key ON document_contents (user_id, document_id)');
        $this->addSql('ALTER TABLE document_contents ADD CONSTRAINT document_contents_document_fk FOREIGN KEY (user_id, document_id) REFERENCES documents (user_id, id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE document_contents');
    }
}
