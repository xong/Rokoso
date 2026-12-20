<?php

declare(strict_types=1);

namespace App\Search;

use App\Entity\Attachment;
use App\Entity\StoredFile;
use App\Service\AttachmentStorage;
use App\Service\FileStorage;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Fills the searchable text of PDFs and text files in the file area and of mail attachments (see TextExtractor).
 * Each file is marked before it is read, so one that breaks the run is not tried again.
 */
final readonly class FileTextIndexer
{
    public function __construct(
        private EntityManagerInterface $em,
        private TextExtractor $extractor,
        private FileStorage $files,
        private AttachmentStorage $attachments,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param int $limit   most files per run (both kinds together)
     * @param int $seconds stop starting new files after this time
     *
     * @return int files read
     */
    public function run(int $limit = 50, int $seconds = 60): int
    {
        $until = microtime(true) + $seconds;
        $done = 0;
        foreach ([StoredFile::class, Attachment::class] as $class) {
            foreach ($this->pending($class, $limit - $done) as $item) {
                if (microtime(true) > $until) {
                    return $done;
                }
                $item->setTextContent(null, $this->clock->now());
                $this->em->flush();

                $path = $item instanceof StoredFile
                    ? $this->files->absolutePath($item->getStoragePath())
                    : $this->attachments->absolutePath($item->getStoragePath());
                $item->setTextContent($this->extractor->extract($path, $item->getMimeType(), $item->getFilename()), $this->clock->now());
                $this->em->flush();
                ++$done;
            }
        }

        return $done;
    }

    /**
     * @template T of StoredFile|Attachment
     *
     * @param class-string<T> $class
     *
     * @return list<T>
     */
    private function pending(string $class, int $limit): array
    {
        if ($limit < 1) {
            return [];
        }

        /* @var list<T> */
        return $this->em->createQueryBuilder()
            ->select('x')
            ->from($class, 'x')
            ->andWhere('x.textIndexedAt IS NULL')
            ->andWhere('x.mimeType = :pdf OR x.mimeType IN (:texts) OR LOWER(x.filename) LIKE :ending')
            ->andWhere('x.size <= :max')
            ->setParameter('pdf', 'application/pdf')
            ->setParameter('texts', TextExtractor::TEXT_TYPES)
            ->setParameter('ending', '%.pdf')
            ->setParameter('max', TextExtractor::MAX_FILE_SIZE)
            ->orderBy('x.id', \SortDirection::Descending)
            ->setMaxResults($limit)
            ->getQuery()->getResult();
    }
}
