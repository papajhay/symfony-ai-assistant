<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261201010000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Allow a conversation containing private PDF attachments to be associated with its visitor session.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE chat_conversation ADD visitor_session_id VARCHAR(64) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE chat_conversation DROP visitor_session_id');
    }
}
