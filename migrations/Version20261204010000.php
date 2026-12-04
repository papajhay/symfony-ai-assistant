<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261204010000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Associate existing PDF conversations with the documentation agent.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("UPDATE chat_conversation SET agent_type = 'documentation' WHERE EXISTS (SELECT 1 FROM chat_conversation_document link WHERE link.conversation_id = chat_conversation.id)");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("UPDATE chat_conversation SET agent_type = 'pedagogical' WHERE agent_type = 'documentation'");
    }
}
