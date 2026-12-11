<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261211000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Move pending email jobs to the PostgreSQL outbox before RabbitMQ delivery';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("UPDATE messenger_messages SET queue_name = 'auth_outbox' WHERE queue_name = 'auth_mail'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("UPDATE messenger_messages SET queue_name = 'auth_mail' WHERE queue_name = 'auth_outbox'");
    }
}
