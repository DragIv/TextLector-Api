<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261211000200 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Remove the empty PostgreSQL message queue after switching to RabbitMQ';
    }

    public function up(Schema $schema): void
    {
        $this->connection->executeStatement('LOCK TABLE messenger_messages IN ACCESS EXCLUSIVE MODE');
        $this->abortIf((int) $this->connection->fetchOne('SELECT COUNT(*) FROM messenger_messages') !== 0, 'Deliver pending PostgreSQL messages before removing the table.');
        $this->addSql('DROP TABLE messenger_messages');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('CREATE TABLE messenger_messages (id BIGSERIAL PRIMARY KEY, body TEXT NOT NULL, headers TEXT NOT NULL, queue_name VARCHAR(190) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, available_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, delivered_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL)');
        $this->addSql('CREATE INDEX messenger_queue ON messenger_messages (queue_name, available_at, delivered_at, id)');
    }
}
