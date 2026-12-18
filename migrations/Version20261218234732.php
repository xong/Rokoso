<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261218234732 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Private messages of the forum';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE community_conversation (id INT AUTO_INCREMENT NOT NULL, subject VARCHAR(200) DEFAULT NULL, created_at DATETIME NOT NULL, last_message_at DATETIME NOT NULL, organization_id INT NOT NULL, INDEX community_conversation_last (organization_id, last_message_at), INDEX IDX_D59F9E7632C8A3DE (organization_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE community_conversation_member (id INT AUTO_INCREMENT NOT NULL, read_at DATETIME DEFAULT NULL, unread_since DATETIME DEFAULT NULL, left_at DATETIME DEFAULT NULL, conversation_id INT NOT NULL, member_id INT NOT NULL, UNIQUE INDEX community_conversation_member_unique (conversation_id, member_id), INDEX IDX_63DF76B39AC0396 (conversation_id), INDEX IDX_63DF76B37597D3FE (member_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE community_message (id INT AUTO_INCREMENT NOT NULL, created_at DATETIME NOT NULL, deleted_at DATETIME DEFAULT NULL, reported_at DATETIME DEFAULT NULL, report_reason VARCHAR(1000) DEFAULT NULL, reviewed_at DATETIME DEFAULT NULL, body LONGTEXT NOT NULL, reported_by_id INT DEFAULT NULL, conversation_id INT NOT NULL, author_id INT DEFAULT NULL, INDEX community_message_reported (reported_at, reviewed_at), INDEX IDX_9278592C71CE806 (reported_by_id), INDEX IDX_9278592C9AC0396 (conversation_id), INDEX IDX_9278592CF675F31B (author_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE community_conversation ADD CONSTRAINT FK_D59F9E7632C8A3DE FOREIGN KEY (organization_id) REFERENCES organization (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE community_conversation_member ADD CONSTRAINT FK_63DF76B39AC0396 FOREIGN KEY (conversation_id) REFERENCES community_conversation (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE community_conversation_member ADD CONSTRAINT FK_63DF76B37597D3FE FOREIGN KEY (member_id) REFERENCES community_member (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE community_message ADD CONSTRAINT FK_9278592C71CE806 FOREIGN KEY (reported_by_id) REFERENCES community_member (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE community_message ADD CONSTRAINT FK_9278592C9AC0396 FOREIGN KEY (conversation_id) REFERENCES community_conversation (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE community_message ADD CONSTRAINT FK_9278592CF675F31B FOREIGN KEY (author_id) REFERENCES community_member (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE community_member ADD allow_messages TINYINT DEFAULT 1 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE community_conversation DROP FOREIGN KEY FK_D59F9E7632C8A3DE');
        $this->addSql('ALTER TABLE community_conversation_member DROP FOREIGN KEY FK_63DF76B39AC0396');
        $this->addSql('ALTER TABLE community_conversation_member DROP FOREIGN KEY FK_63DF76B37597D3FE');
        $this->addSql('ALTER TABLE community_message DROP FOREIGN KEY FK_9278592C71CE806');
        $this->addSql('ALTER TABLE community_message DROP FOREIGN KEY FK_9278592C9AC0396');
        $this->addSql('ALTER TABLE community_message DROP FOREIGN KEY FK_9278592CF675F31B');
        $this->addSql('DROP TABLE community_conversation');
        $this->addSql('DROP TABLE community_conversation_member');
        $this->addSql('DROP TABLE community_message');
        $this->addSql('ALTER TABLE community_member DROP allow_messages');
    }
}
