<?php

declare(strict_types=1);

namespace App\Command;

use App\Search\FileTextIndexer;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Reads the text of new PDFs and text files for the search. Run via cron, e.g. every 5 minutes.
 */
#[AsCommand(name: 'app:files:index', description: 'Text neuer PDF- und Textdateien für die Suche auslesen')]
final readonly class FilesIndexCommand
{
    public function __construct(private FileTextIndexer $indexer)
    {
    }

    public function __invoke(SymfonyStyle $io, #[Option(description: 'Höchstens so viele Dateien')] int $limit = 50): int
    {
        $io->writeln(\sprintf('%d Datei(en) gelesen', $this->indexer->run(max(1, $limit))));

        return 0;
    }
}
