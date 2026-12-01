<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261201030000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Use Doctrine native JSON mapping for extracted PDF page data.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE pdf_document ALTER extracted_pages TYPE JSON USING extracted_pages::json');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE pdf_document ALTER extracted_pages TYPE JSONB USING extracted_pages::jsonb');
    }
}
