<?php

declare(strict_types=1);

namespace App\Search;

use App\Entity\CalendarItem;
use App\Entity\Contact;
use App\Entity\ForumTopic;
use App\Entity\Message;
use App\Entity\Resolution;
use App\Entity\StoredFile;
use App\Entity\User;
use App\Entity\WikiPage;
use App\Mail\MessageFilter;
use App\Repository\CalendarItemRepository;
use App\Repository\ContactRepository;
use App\Repository\FolderRepository;
use App\Repository\ForumTopicRepository;
use App\Repository\MessageRepository;
use App\Repository\ResolutionRepository;
use App\Repository\StoredFileRepository;
use App\Repository\WikiPageRepository;

/**
 * Typo tolerance for the global search: when nothing is found, each word of the query that appears in none of the
 * titles the user can see is replaced by the closest such word (Levenshtein distance 1, from 7 letters 2).
 * The vocabulary comes from the same repositories as the search, so it never reveals anything hidden.
 */
final readonly class SpellingSuggester
{
    private const int MIN_WORD = 4;
    private const int SAMPLE = 300;

    public function __construct(
        private MessageRepository $messages,
        private ForumTopicRepository $topics,
        private ContactRepository $contacts,
        private CalendarItemRepository $items,
        private ResolutionRepository $resolutions,
        private WikiPageRepository $wiki,
        private StoredFileRepository $files,
        private FolderRepository $folders,
    ) {
    }

    /** The corrected query, or null if no word needed (or allowed) a correction. */
    public function suggest(User $user, string $query): ?string
    {
        $words = preg_split('/(\s+)/u', trim($query), -1, \PREG_SPLIT_DELIM_CAPTURE | \PREG_SPLIT_NO_EMPTY) ?: [];
        if ([] === array_filter($words, static fn (string $w): bool => mb_strlen($w) >= self::MIN_WORD && 1 !== preg_match('/["*]/', $w))) {
            return null;
        }
        $vocabulary = $this->vocabulary($user);
        // numeric words become integer keys
        $candidates = array_map(strval(...), array_keys($vocabulary));
        $changed = false;
        foreach ($words as $i => $word) {
            $lower = mb_strtolower($word);
            if (mb_strlen($word) < self::MIN_WORD || isset($vocabulary[$lower]) || 1 === preg_match('/[\s"*]/u', $word)) {
                continue;
            }
            $best = self::closest($lower, $candidates);
            if (null !== $best) {
                // keep a capital first letter as typed ("Elternbeirta" → "Elternbeirat")
                $first = mb_substr($word, 0, 1);
                $words[$i] = $first !== mb_strtolower($first) ? mb_strtoupper(mb_substr($best, 0, 1)).mb_substr($best, 1) : $best;
                $changed = true;
            }
        }

        return $changed ? implode('', $words) : null;
    }

    /**
     * Closest word within the allowed distance; ties go to the earlier (more frequent) word.
     *
     * @param list<string> $candidates
     */
    public static function closest(string $word, array $candidates): ?string
    {
        $length = mb_strlen($word);
        $max = $length >= 7 ? 2 : 1;
        $best = null;
        $bestDistance = $max + 1;
        foreach ($candidates as $candidate) {
            if (abs(mb_strlen($candidate) - $length) > $max) {
                continue;
            }
            $distance = self::distance($word, $candidate, $max);
            if ($distance < $bestDistance) {
                [$best, $bestDistance] = [$candidate, $distance];
            }
        }

        return $best;
    }

    /** Levenshtein distance on characters (not bytes, so umlauts count once), stopping early above $max. */
    public static function distance(string $a, string $b, int $max = \PHP_INT_MAX): int
    {
        $a = mb_str_split($a);
        $b = mb_str_split($b);
        $previous = range(0, \count($b));
        foreach ($a as $i => $charA) {
            $current = [$i + 1];
            $rowMin = $i + 1;
            foreach ($b as $j => $charB) {
                $current[$j + 1] = min($previous[$j + 1] + 1, $current[$j] + 1, $previous[$j] + ($charA === $charB ? 0 : 1));
                $rowMin = min($rowMin, $current[$j + 1]);
            }
            if ($rowMin > $max) {
                return $max + 1;
            }
            $previous = $current;
        }

        return $previous[\count($b)];
    }

    /**
     * Words of visible titles and names, most frequent first.
     *
     * @return array<int|string, int> word => count
     */
    private function vocabulary(User $user): array
    {
        $texts = [
            ...array_map(static fn (ForumTopic $t): string => $t->getTitle(), $this->topics->search($user, '', self::SAMPLE)),
            ...array_map(static fn (CalendarItem $i): string => $i->getTitle().' '.$i->getLocation(), $this->items->search($user, '', self::SAMPLE)),
            ...array_map(static fn (Resolution $r): string => $r->getTitle(), $this->resolutions->search($user, limit: self::SAMPLE)),
            ...array_map(static fn (WikiPage $p): string => $p->getTitle(), $this->wiki->findVisibleFor($user)),
            ...array_map(static fn (Contact $c): string => $c->getDisplayName().' '.$c->getCompany().' '.$c->getPosition(), \array_slice($this->contacts->search($user), 0, self::SAMPLE)),
            ...array_map(static fn (Message $m): string => $m->getSubject(), $this->messages->findForList($user, new MessageFilter('all'))),
            ...array_map(static fn (StoredFile $f): string => pathinfo($f->getFilename(), \PATHINFO_FILENAME), $this->files->searchInFolders($this->folders->findVisibleFor($user), '', self::SAMPLE)),
        ];
        $counts = [];
        foreach ($texts as $text) {
            foreach (preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text), -1, \PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
                if (mb_strlen($word) >= self::MIN_WORD - 1) {
                    $counts[$word] = ($counts[$word] ?? 0) + 1;
                }
            }
        }
        arsort($counts);

        return $counts;
    }
}
