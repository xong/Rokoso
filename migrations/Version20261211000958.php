<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Public forum (community) of an organization.
 */
final class Version20261211000958 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Public forum: members, categories, topics, posts, likes, flags, bookmarks, notifications';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE community_bookmark (id INT AUTO_INCREMENT NOT NULL, created_at DATETIME NOT NULL, post_id INT NOT NULL, member_id INT NOT NULL, UNIQUE INDEX community_bookmark_unique (post_id, member_id), INDEX IDX_2824573A4B89032C (post_id), INDEX IDX_2824573A7597D3FE (member_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE community_category (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(80) NOT NULL, slug VARCHAR(60) NOT NULL, description VARCHAR(500) DEFAULT NULL, color VARCHAR(7) NOT NULL, position INT NOT NULL, access VARCHAR(20) NOT NULL, moderators_only TINYINT NOT NULL, solutions TINYINT NOT NULL, topic_count INT NOT NULL, organization_id INT NOT NULL, UNIQUE INDEX community_category_slug (organization_id, slug), INDEX IDX_F40ADCE632C8A3DE (organization_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE community_flag (id INT AUTO_INCREMENT NOT NULL, message VARCHAR(1000) DEFAULT NULL, created_at DATETIME NOT NULL, resolved_at DATETIME DEFAULT NULL, agreed TINYINT DEFAULT NULL, reason VARCHAR(20) NOT NULL, post_id INT NOT NULL, member_id INT NOT NULL, UNIQUE INDEX community_flag_unique (post_id, member_id), INDEX IDX_10A501504B89032C (post_id), INDEX IDX_10A501507597D3FE (member_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE community_like (id INT AUTO_INCREMENT NOT NULL, created_at DATETIME NOT NULL, post_id INT NOT NULL, member_id INT NOT NULL, UNIQUE INDEX community_like_unique (post_id, member_id), INDEX IDX_6D32AA794B89032C (post_id), INDEX IDX_6D32AA797597D3FE (member_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE community_member (id INT AUTO_INCREMENT NOT NULL, username VARCHAR(20) NOT NULL, name VARCHAR(80) DEFAULT NULL, bio VARCHAR(1000) DEFAULT NULL, trust_level SMALLINT NOT NULL, approved_posts INT NOT NULL, post_count INT NOT NULL, likes_received INT NOT NULL, moderator TINYINT NOT NULL, suspended_until DATETIME DEFAULT NULL, suspend_reason VARCHAR(500) DEFAULT NULL, email VARCHAR(10) NOT NULL, last_digest_at DATETIME DEFAULT NULL, last_seen_at DATETIME DEFAULT NULL, created_at DATETIME NOT NULL, deleted_at DATETIME DEFAULT NULL, organization_id INT NOT NULL, user_id INT NOT NULL, INDEX community_member_user (organization_id, user_id), UNIQUE INDEX community_member_username (organization_id, username), INDEX IDX_12E0F8B32C8A3DE (organization_id), INDEX IDX_12E0F8BA76ED395 (user_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE community_notification (id INT AUTO_INCREMENT NOT NULL, created_at DATETIME NOT NULL, read_at DATETIME DEFAULT NULL, emailed_at DATETIME DEFAULT NULL, type VARCHAR(20) NOT NULL, member_id INT NOT NULL, post_id INT NOT NULL, actor_id INT DEFAULT NULL, INDEX community_notification_unread (member_id, read_at), INDEX IDX_E045CE557597D3FE (member_id), INDEX IDX_E045CE554B89032C (post_id), INDEX IDX_E045CE5510DAF24A (actor_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE community_post (id INT AUTO_INCREMENT NOT NULL, number INT NOT NULL, body LONGTEXT NOT NULL, created_at DATETIME NOT NULL, edited_at DATETIME DEFAULT NULL, reply_to INT DEFAULT NULL, like_count INT NOT NULL, pending TINYINT NOT NULL, hidden_at DATETIME DEFAULT NULL, deleted_at DATETIME DEFAULT NULL, topic_id INT NOT NULL, author_id INT DEFAULT NULL, INDEX community_post_number (topic_id, number), INDEX IDX_9BDB86471F55203D (topic_id), INDEX IDX_9BDB8647F675F31B (author_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE community_topic (id INT AUTO_INCREMENT NOT NULL, title VARCHAR(200) NOT NULL, created_at DATETIME NOT NULL, last_post_at DATETIME NOT NULL, post_count INT NOT NULL, highest_number INT NOT NULL, last_number INT NOT NULL, views INT NOT NULL, like_count INT NOT NULL, pinned TINYINT NOT NULL, closed TINYINT NOT NULL, pending TINYINT NOT NULL, deleted_at DATETIME DEFAULT NULL, last_poster_id INT DEFAULT NULL, solution_id INT DEFAULT NULL, category_id INT NOT NULL, author_id INT DEFAULT NULL, INDEX community_topic_last_post (last_post_at), INDEX IDX_E630A45F4C79B303 (last_poster_id), INDEX IDX_E630A45F1C0BE183 (solution_id), INDEX IDX_E630A45F12469DE2 (category_id), INDEX IDX_E630A45FF675F31B (author_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE community_topic_user (id INT AUTO_INCREMENT NOT NULL, last_read INT NOT NULL, level VARCHAR(10) NOT NULL, topic_id INT NOT NULL, member_id INT NOT NULL, UNIQUE INDEX community_topic_user_unique (topic_id, member_id), INDEX IDX_84B3C1E01F55203D (topic_id), INDEX IDX_84B3C1E07597D3FE (member_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE community_bookmark ADD CONSTRAINT FK_2824573A4B89032C FOREIGN KEY (post_id) REFERENCES community_post (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE community_bookmark ADD CONSTRAINT FK_2824573A7597D3FE FOREIGN KEY (member_id) REFERENCES community_member (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE community_category ADD CONSTRAINT FK_F40ADCE632C8A3DE FOREIGN KEY (organization_id) REFERENCES organization (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE community_flag ADD CONSTRAINT FK_10A501504B89032C FOREIGN KEY (post_id) REFERENCES community_post (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE community_flag ADD CONSTRAINT FK_10A501507597D3FE FOREIGN KEY (member_id) REFERENCES community_member (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE community_like ADD CONSTRAINT FK_6D32AA794B89032C FOREIGN KEY (post_id) REFERENCES community_post (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE community_like ADD CONSTRAINT FK_6D32AA797597D3FE FOREIGN KEY (member_id) REFERENCES community_member (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE community_member ADD CONSTRAINT FK_12E0F8B32C8A3DE FOREIGN KEY (organization_id) REFERENCES organization (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE community_member ADD CONSTRAINT FK_12E0F8BA76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE community_notification ADD CONSTRAINT FK_E045CE557597D3FE FOREIGN KEY (member_id) REFERENCES community_member (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE community_notification ADD CONSTRAINT FK_E045CE554B89032C FOREIGN KEY (post_id) REFERENCES community_post (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE community_notification ADD CONSTRAINT FK_E045CE5510DAF24A FOREIGN KEY (actor_id) REFERENCES community_member (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE community_post ADD CONSTRAINT FK_9BDB86471F55203D FOREIGN KEY (topic_id) REFERENCES community_topic (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE community_post ADD CONSTRAINT FK_9BDB8647F675F31B FOREIGN KEY (author_id) REFERENCES community_member (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE community_topic ADD CONSTRAINT FK_E630A45F4C79B303 FOREIGN KEY (last_poster_id) REFERENCES community_member (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE community_topic ADD CONSTRAINT FK_E630A45F1C0BE183 FOREIGN KEY (solution_id) REFERENCES community_post (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE community_topic ADD CONSTRAINT FK_E630A45F12469DE2 FOREIGN KEY (category_id) REFERENCES community_category (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE community_topic ADD CONSTRAINT FK_E630A45FF675F31B FOREIGN KEY (author_id) REFERENCES community_member (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE community_topic_user ADD CONSTRAINT FK_84B3C1E01F55203D FOREIGN KEY (topic_id) REFERENCES community_topic (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE community_topic_user ADD CONSTRAINT FK_84B3C1E07597D3FE FOREIGN KEY (member_id) REFERENCES community_member (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE public_settings ADD forum_enabled TINYINT DEFAULT 0 NOT NULL, ADD forum_signup TINYINT DEFAULT 1 NOT NULL, ADD forum_about LONGTEXT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE community_bookmark DROP FOREIGN KEY FK_2824573A4B89032C');
        $this->addSql('ALTER TABLE community_bookmark DROP FOREIGN KEY FK_2824573A7597D3FE');
        $this->addSql('ALTER TABLE community_category DROP FOREIGN KEY FK_F40ADCE632C8A3DE');
        $this->addSql('ALTER TABLE community_flag DROP FOREIGN KEY FK_10A501504B89032C');
        $this->addSql('ALTER TABLE community_flag DROP FOREIGN KEY FK_10A501507597D3FE');
        $this->addSql('ALTER TABLE community_like DROP FOREIGN KEY FK_6D32AA794B89032C');
        $this->addSql('ALTER TABLE community_like DROP FOREIGN KEY FK_6D32AA797597D3FE');
        $this->addSql('ALTER TABLE community_member DROP FOREIGN KEY FK_12E0F8B32C8A3DE');
        $this->addSql('ALTER TABLE community_member DROP FOREIGN KEY FK_12E0F8BA76ED395');
        $this->addSql('ALTER TABLE community_notification DROP FOREIGN KEY FK_E045CE557597D3FE');
        $this->addSql('ALTER TABLE community_notification DROP FOREIGN KEY FK_E045CE554B89032C');
        $this->addSql('ALTER TABLE community_notification DROP FOREIGN KEY FK_E045CE5510DAF24A');
        $this->addSql('ALTER TABLE community_post DROP FOREIGN KEY FK_9BDB86471F55203D');
        $this->addSql('ALTER TABLE community_post DROP FOREIGN KEY FK_9BDB8647F675F31B');
        $this->addSql('ALTER TABLE community_topic DROP FOREIGN KEY FK_E630A45F4C79B303');
        $this->addSql('ALTER TABLE community_topic DROP FOREIGN KEY FK_E630A45F1C0BE183');
        $this->addSql('ALTER TABLE community_topic DROP FOREIGN KEY FK_E630A45F12469DE2');
        $this->addSql('ALTER TABLE community_topic DROP FOREIGN KEY FK_E630A45FF675F31B');
        $this->addSql('ALTER TABLE community_topic_user DROP FOREIGN KEY FK_84B3C1E01F55203D');
        $this->addSql('ALTER TABLE community_topic_user DROP FOREIGN KEY FK_84B3C1E07597D3FE');
        $this->addSql('DROP TABLE community_bookmark');
        $this->addSql('DROP TABLE community_category');
        $this->addSql('DROP TABLE community_flag');
        $this->addSql('DROP TABLE community_like');
        $this->addSql('DROP TABLE community_member');
        $this->addSql('DROP TABLE community_notification');
        $this->addSql('DROP TABLE community_post');
        $this->addSql('DROP TABLE community_topic');
        $this->addSql('DROP TABLE community_topic_user');
        $this->addSql('ALTER TABLE public_settings DROP forum_enabled, DROP forum_signup, DROP forum_about');
    }
}
