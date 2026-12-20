<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Asking members to confirm having read a topic (acknowledgements).
 */
final class Version20261220155531 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Topic acknowledgements';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE acknowledgement (id INT AUTO_INCREMENT NOT NULL, created_at DATETIME NOT NULL, forum_topic_id INT DEFAULT NULL, community_topic_id INT DEFAULT NULL, user_id INT NOT NULL, UNIQUE INDEX acknowledgement_forum (user_id, forum_topic_id), UNIQUE INDEX acknowledgement_community (user_id, community_topic_id), INDEX IDX_118AB7B538A6ADDA (forum_topic_id), INDEX IDX_118AB7B5ED13E51A (community_topic_id), INDEX IDX_118AB7B5A76ED395 (user_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE acknowledgement ADD CONSTRAINT FK_118AB7B538A6ADDA FOREIGN KEY (forum_topic_id) REFERENCES forum_topic (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE acknowledgement ADD CONSTRAINT FK_118AB7B5ED13E51A FOREIGN KEY (community_topic_id) REFERENCES community_topic (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE acknowledgement ADD CONSTRAINT FK_118AB7B5A76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE community_topic ADD acknowledge_required TINYINT DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE forum_topic ADD acknowledge_required TINYINT DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE acknowledgement DROP FOREIGN KEY FK_118AB7B538A6ADDA');
        $this->addSql('ALTER TABLE acknowledgement DROP FOREIGN KEY FK_118AB7B5ED13E51A');
        $this->addSql('ALTER TABLE acknowledgement DROP FOREIGN KEY FK_118AB7B5A76ED395');
        $this->addSql('DROP TABLE acknowledgement');
        $this->addSql('ALTER TABLE community_topic DROP acknowledge_required');
        $this->addSql('ALTER TABLE forum_topic DROP acknowledge_required');
    }
}
