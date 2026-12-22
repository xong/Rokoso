<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\Entity\Message;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222140000 extends AbstractMigration
{
    private const int BATCH = 500;

    public function getDescription(): string
    {
        return 'Message snippets without Markdown';
    }

    public function up(Schema $schema): void
    {
        $lastId = 0;
        do {
            // without text part the snippet comes from the HTML part and has no Markdown
            $rows = $this->connection->fetchAllAssociative(
                "SELECT id, snippet, LEFT(text_body, 10000) AS body FROM message WHERE id > ? AND TRIM(text_body) <> '' ORDER BY id LIMIT ".self::BATCH,
                [$lastId],
            );
            foreach ($rows as $row) {
                $lastId = (int) $row['id'];
                // only whitespace: taken from the HTML part, see Message::setBody()
                if ('' === trim((string) $row['body'])) {
                    continue;
                }
                $snippet = Message::snippetOf((string) $row['body']);
                if ($snippet !== $row['snippet']) {
                    $this->addSql('UPDATE message SET snippet = ? WHERE id = ?', [$snippet, $lastId]);
                }
            }
        } while (self::BATCH === \count($rows));
    }

    public function down(Schema $schema): void
    {
        // the snippets stay readable, nothing to restore
    }
}
