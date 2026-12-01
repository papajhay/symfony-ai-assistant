<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261201020000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Persist extracted PDF text and page boundaries on each private document.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE pdf_document ADD page_count INT DEFAULT NULL');
        $this->addSql('ALTER TABLE pdf_document ADD extracted_text TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE pdf_document ADD extracted_pages JSONB DEFAULT NULL');
        $this->addSql('ALTER TABLE pdf_document ADD processing_error TEXT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE pdf_document DROP page_count');
        $this->addSql('ALTER TABLE pdf_document DROP extracted_text');
        $this->addSql('ALTER TABLE pdf_document DROP extracted_pages');
        $this->addSql('ALTER TABLE pdf_document DROP processing_error');
    }
}
