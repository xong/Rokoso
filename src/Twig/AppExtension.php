<?php

declare(strict_types=1);

namespace App\Twig;

use App\Mail\MessageFilter;
use App\Search\Excerpt;
use App\Util\Initials;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;
use Twig\Markup;

final class AppExtension
{
    public function __construct(
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[AsTwigFunction('initials')]
    public function initials(?string $name): string
    {
        return Initials::of((string) $name);
    }

    /** Hues (OKLCH) for avatars with initials: a soft tint per name, picked from tones that stay clear at low chroma. */
    private const AVATAR_HUES = [25, 55, 85, 138, 175, 210, 245, 285, 320, 350];

    /** Steady hue per name for the tinted initials avatar (CSS class avatar-tint). */
    #[AsTwigFunction('avatar_hue')]
    public function avatarHue(?string $name): int
    {
        return self::AVATAR_HUES[crc32(mb_strtolower(trim((string) $name))) % \count(self::AVATAR_HUES)];
    }

    /**
     * Group key for the mail list: today, yesterday, week (7 days), month (30 days), older.
     */
    #[AsTwigFunction('date_group')]
    public function dateGroup(\DateTimeInterface $date): string
    {
        $tz = new \DateTimeZone('Europe/Berlin');
        $day = \DateTimeImmutable::createFromInterface($date)->setTimezone($tz)->setTime(0, 0);
        $today = new \DateTimeImmutable('today', $tz);
        $days = (int) $today->diff($day)->format('%r%a');

        return match (true) {
            $days >= 0 => 'today',
            -1 === $days => 'yesterday',
            $days >= -7 => 'week',
            $days >= -30 => 'month',
            default => 'older',
        };
    }

    /**
     * Compact list date: "14:05" today, "Mo 14:05" this week, "03.10." this year, else "03.10.2025".
     * Future dates always carry the day: "Morgen 19:30", "Di 19:30" within six days, then "Di 29.12. 19:00".
     */
    #[AsTwigFilter('short_date')]
    public function shortDate(\DateTimeInterface $date): string
    {
        $tz = new \DateTimeZone('Europe/Berlin');
        $local = \DateTimeImmutable::createFromInterface($date)->setTimezone($tz);
        $days = (int) (new \DateTimeImmutable('today', $tz))->diff($local->setTime(0, 0))->format('%r%a');
        if ($days > 0) {
            $day = match (true) {
                1 === $days => $this->translator->trans('date.tomorrow'),
                $days < 7 => $this->translator->trans('date.weekday.'.$local->format('w')),
                default => $this->translator->trans('date.weekday.'.$local->format('w')).' '.$local->format($local->format('Y') === date('Y') ? 'd.m.' : 'd.m.Y'),
            };

            return $day.' '.$local->format('H:i');
        }

        return match ($this->dateGroup($date)) {
            'today' => $local->format('H:i'),
            'yesterday', 'week' => $this->translator->trans('date.weekday.'.$local->format('w')).' '.$local->format('H:i'),
            default => $local->format('Y') === date('Y') ? $local->format('d.m.') : $local->format('d.m.Y'),
        };
    }

    /**
     * Full date with weekday for appointments: "Do 14.01.2027 19:00", with an end "… 19:00 – 21:00" (its date only if it differs).
     */
    #[AsTwigFilter('weekday_date')]
    public function weekdayDate(\DateTimeInterface $date, ?\DateTimeInterface $end = null, bool $time = true): string
    {
        $tz = new \DateTimeZone('Europe/Berlin');
        $format = fn (\DateTimeImmutable $d): string => $this->translator->trans('date.weekday.'.$d->format('w')).' '.$d->format($time ? 'd.m.Y H:i' : 'd.m.Y');
        $from = \DateTimeImmutable::createFromInterface($date)->setTimezone($tz);
        if (null === $end) {
            return $format($from);
        }
        $to = \DateTimeImmutable::createFromInterface($end)->setTimezone($tz);
        if ($from->format('Y-m-d') !== $to->format('Y-m-d')) {
            return $format($from).' – '.$format($to);
        }

        return $format($from).($time ? ' – '.$to->format('H:i') : '');
    }

    /**
     * Human readable file size, e.g. "1,2 MB".
     */
    #[AsTwigFilter('filesize')]
    public function filesize(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $i = 0;
        $size = (float) $bytes;
        while ($size >= 1024 && $i < \count($units) - 1) {
            $size /= 1024;
            ++$i;
        }

        return number_format($size, 0 === $i ? 0 : 1, ',', '.').' '.$units[$i];
    }

    /**
     * Search result: the part of a long text (email, wiki page, text of a PDF) around the first hit with the search words
     * marked; null when none of the texts has a hit.
     *
     * @param string|iterable<?string>|null $texts
     */
    #[AsTwigFunction('text_snippet')]
    public function textSnippet(string|iterable|null $texts, string $query, int $length = 160): ?Markup
    {
        $words = self::searchWords($query);
        foreach (is_iterable($texts) ? $texts : [$texts] as $text) {
            $snippet = null === $text ? null : Excerpt::around(Excerpt::plain($text), $words, $length);
            if (null !== $snippet) {
                return new Markup(Excerpt::mark($snippet, $words), 'UTF-8');
            }
        }

        return null;
    }

    /** Title of a search result with the search words marked (escaped HTML). */
    #[AsTwigFilter('search_mark', isSafe: ['html'])]
    public function searchMark(?string $text, string $query): string
    {
        return Excerpt::mark((string) $text, self::searchWords($query));
    }

    /**
     * The search as typed first (most areas look for it as a whole), then its words and "phrases" (emails).
     *
     * @return list<string>
     */
    private static function searchWords(string $query): array
    {
        $query = trim($query);
        $terms = array_filter(new MessageFilter('all', query: $query)->terms(), static fn (string $t): bool => mb_strlen($t) > 2);

        return array_values(array_unique('' === $query ? [] : [$query, ...$terms]));
    }
}
