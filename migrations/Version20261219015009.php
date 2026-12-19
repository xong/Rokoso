<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Statements in the handbook: pages put to a circular vote, comments per paragraph.
 */
final class Version20261219015009 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Statements: wiki_page.statement/statement_poll, comments on wiki pages and paragraphs';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE comment ADD paragraph INT DEFAULT NULL, ADD quote VARCHAR(200) DEFAULT NULL, ADD wiki_page_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE comment ADD CONSTRAINT FK_9474526CC4759321 FOREIGN KEY (wiki_page_id) REFERENCES wiki_page (id) ON DELETE CASCADE');
        $this->addSql('CREATE INDEX IDX_9474526CC4759321 ON comment (wiki_page_id)');
        $this->addSql('ALTER TABLE wiki_page ADD statement TINYINT DEFAULT 0 NOT NULL, ADD statement_poll_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE wiki_page ADD CONSTRAINT FK_9428768936ADE351 FOREIGN KEY (statement_poll_id) REFERENCES poll (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_9428768936ADE351 ON wiki_page (statement_poll_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE comment DROP FOREIGN KEY FK_9474526CC4759321');
        $this->addSql('DROP INDEX IDX_9474526CC4759321 ON comment');
        $this->addSql('ALTER TABLE comment DROP paragraph, DROP quote, DROP wiki_page_id');
        $this->addSql('ALTER TABLE wiki_page DROP FOREIGN KEY FK_9428768936ADE351');
        $this->addSql('DROP INDEX IDX_9428768936ADE351 ON wiki_page');
        $this->addSql('ALTER TABLE wiki_page DROP statement, DROP statement_poll_id');
    }
}
