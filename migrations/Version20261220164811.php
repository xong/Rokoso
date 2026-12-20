<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Passkeys (WebAuthn) for signing in without a password.
 */
final class Version20261220164811 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Passkeys';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE passkey (id INT AUTO_INCREMENT NOT NULL, created_at DATETIME NOT NULL, last_used_at DATETIME DEFAULT NULL, credential_hash VARCHAR(64) NOT NULL, record LONGTEXT NOT NULL, name VARCHAR(100) NOT NULL, user_id INT NOT NULL, UNIQUE INDEX UNIQ_85347C23172F91 (credential_hash), INDEX IDX_85347CA76ED395 (user_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE passkey ADD CONSTRAINT FK_85347CA76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE passkey DROP FOREIGN KEY FK_85347CA76ED395');
        $this->addSql('DROP TABLE passkey');
    }
}
