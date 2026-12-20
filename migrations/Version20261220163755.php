<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Searchable text of PDFs and text files (file area and mail attachments).
 */
final class Version20261220163755 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Text content of files for the search';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE attachment ADD text_content LONGTEXT DEFAULT NULL, ADD text_indexed_at DATETIME DEFAULT NULL');
        $this->addSql('ALTER TABLE stored_file ADD text_content LONGTEXT DEFAULT NULL, ADD text_indexed_at DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE attachment DROP text_content, DROP text_indexed_at');
        $this->addSql('ALTER TABLE stored_file DROP text_content, DROP text_indexed_at');
    }
}
