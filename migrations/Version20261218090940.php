<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Closed groups of the public forum (members, invitation links) and the forum setting for groups by members.
 */
final class Version20261218090940 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Public forum: closed groups with members and invitation links';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE community_group (id INT AUTO_INCREMENT NOT NULL, visibility VARCHAR(20) NOT NULL, members_invite TINYINT NOT NULL, member_count INT NOT NULL, created_at DATETIME NOT NULL, archived_at DATETIME DEFAULT NULL, category_id INT NOT NULL, created_by_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_16B03E8112469DE2 (category_id), INDEX IDX_16B03E81B03A8386 (created_by_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE community_group_invite (id INT AUTO_INCREMENT NOT NULL, token_hash VARCHAR(64) NOT NULL, expires_at DATETIME NOT NULL, max_uses INT DEFAULT NULL, uses INT NOT NULL, approval TINYINT NOT NULL, created_at DATETIME NOT NULL, revoked_at DATETIME DEFAULT NULL, group_id INT NOT NULL, created_by_id INT DEFAULT NULL, INDEX community_group_invite_token (token_hash), INDEX IDX_4B757098FE54D947 (group_id), INDEX IDX_4B757098B03A8386 (created_by_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE community_group_member (id INT AUTO_INCREMENT NOT NULL, role VARCHAR(10) NOT NULL, pending TINYINT NOT NULL, level VARCHAR(10) NOT NULL, created_at DATETIME NOT NULL, group_id INT NOT NULL, member_id INT NOT NULL, invited_by_id INT DEFAULT NULL, UNIQUE INDEX community_group_member_unique (group_id, member_id), INDEX IDX_FC739A37FE54D947 (group_id), INDEX IDX_FC739A377597D3FE (member_id), INDEX IDX_FC739A37A7B4A7E3 (invited_by_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE community_group ADD CONSTRAINT FK_16B03E8112469DE2 FOREIGN KEY (category_id) REFERENCES community_category (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE community_group ADD CONSTRAINT FK_16B03E81B03A8386 FOREIGN KEY (created_by_id) REFERENCES community_member (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE community_group_invite ADD CONSTRAINT FK_4B757098FE54D947 FOREIGN KEY (group_id) REFERENCES community_group (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE community_group_invite ADD CONSTRAINT FK_4B757098B03A8386 FOREIGN KEY (created_by_id) REFERENCES community_member (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE community_group_member ADD CONSTRAINT FK_FC739A37FE54D947 FOREIGN KEY (group_id) REFERENCES community_group (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE community_group_member ADD CONSTRAINT FK_FC739A377597D3FE FOREIGN KEY (member_id) REFERENCES community_member (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE community_group_member ADD CONSTRAINT FK_FC739A37A7B4A7E3 FOREIGN KEY (invited_by_id) REFERENCES community_member (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE public_settings ADD forum_groups TINYINT DEFAULT 1 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE community_group DROP FOREIGN KEY FK_16B03E8112469DE2');
        $this->addSql('ALTER TABLE community_group DROP FOREIGN KEY FK_16B03E81B03A8386');
        $this->addSql('ALTER TABLE community_group_invite DROP FOREIGN KEY FK_4B757098FE54D947');
        $this->addSql('ALTER TABLE community_group_invite DROP FOREIGN KEY FK_4B757098B03A8386');
        $this->addSql('ALTER TABLE community_group_member DROP FOREIGN KEY FK_FC739A37FE54D947');
        $this->addSql('ALTER TABLE community_group_member DROP FOREIGN KEY FK_FC739A377597D3FE');
        $this->addSql('ALTER TABLE community_group_member DROP FOREIGN KEY FK_FC739A37A7B4A7E3');
        $this->addSql('DROP TABLE community_group');
        $this->addSql('DROP TABLE community_group_invite');
        $this->addSql('DROP TABLE community_group_member');
        $this->addSql('ALTER TABLE public_settings DROP forum_groups');
    }
}
