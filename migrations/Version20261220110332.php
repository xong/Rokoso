<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Plus-address test of mailboxes and personal reply addresses of notifications (answering by email).
 */
final class Version20261220110332 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Answering notifications by email: plus-address test, reply addresses';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE mail_reply_address (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(16) NOT NULL, created_at DATETIME NOT NULL, used_at DATETIME DEFAULT NULL, kind VARCHAR(20) NOT NULL, target_id INT NOT NULL, user_id INT NOT NULL, organization_id INT NOT NULL, UNIQUE INDEX mail_reply_address_code (code), UNIQUE INDEX mail_reply_address_target (user_id, kind, target_id), INDEX IDX_AD2044FA76ED395 (user_id), INDEX IDX_AD2044F32C8A3DE (organization_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE mail_reply_address ADD CONSTRAINT FK_AD2044FA76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE mail_reply_address ADD CONSTRAINT FK_AD2044F32C8A3DE FOREIGN KEY (organization_id) REFERENCES organization (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE mail_account ADD plus_test_code VARCHAR(16) DEFAULT NULL, ADD plus_test_sent_at DATETIME DEFAULT NULL, ADD plus_verified_at DATETIME DEFAULT NULL, ADD reply_by_mail TINYINT DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE notification ADD reply_kind VARCHAR(20) DEFAULT NULL, ADD reply_id INT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE mail_reply_address DROP FOREIGN KEY FK_AD2044FA76ED395');
        $this->addSql('ALTER TABLE mail_reply_address DROP FOREIGN KEY FK_AD2044F32C8A3DE');
        $this->addSql('DROP TABLE mail_reply_address');
        $this->addSql('ALTER TABLE mail_account DROP plus_test_code, DROP plus_test_sent_at, DROP plus_verified_at, DROP reply_by_mail');
        $this->addSql('ALTER TABLE notification DROP reply_kind, DROP reply_id');
    }
}
