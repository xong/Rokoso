<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Sent mails: answer of the SMTP server and addresses not reached; mail accounts: last sending and its error';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE message ADD smtp_reply VARCHAR(255) DEFAULT NULL, ADD draft_id INT DEFAULT NULL, ADD delivery_problems JSON DEFAULT NULL');
        $this->addSql('ALTER TABLE mail_account ADD last_sent_at DATETIME DEFAULT NULL, ADD last_send_error LONGTEXT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE message DROP smtp_reply, DROP draft_id, DROP delivery_problems');
        $this->addSql('ALTER TABLE mail_account DROP last_sent_at, DROP last_send_error');
    }
}
