<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261204000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Persist the selected AI agent on each conversation.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE chat_conversation ADD agent_type VARCHAR(20) NOT NULL DEFAULT 'pedagogical'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE chat_conversation DROP agent_type');
    }
}
