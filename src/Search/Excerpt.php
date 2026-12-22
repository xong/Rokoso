<?php

declare(strict_types=1);

namespace App\Search;

/**
 * Search results: the part of a long text around the first hit, with the search words marked.
 */
final class Excerpt
{
    /** Markdown reduced to what is written: rules and code fences go, link texts and list numbers stay. Order matters. */
    private const array MARKDOWN = [
        // whole lines: code fences, rules and underlined headings, the editor's placeholder for empty paragraphs
        '/^\h*(?:`{3,}|~{3,}).*$/mu' => '',
        '/^\h*([-*_=])(?:\h*\1){2,}\h*$/mu' => '',
        '/^\h*&nbsp;\h*$/mu' => '',
        // headings, quotes and bullets; no numbers, "24. Dezember" is not a list
        '/^\h*(?:(?:#{1,6}|[-*+])\h+|>\h*)+/mu' => '',
        // images first, they may be the text of a link
        '/!\[([^\[\]]*)\]\((?:[^()\s]|\([^()\s]*\))*(?:\s+"[^"]*")?\)/u' => '$1',
        '/(?<!\\\\)\[([^\[\]]*)\]\((?:[^()\s]|\([^()\s]*\))*(?:\s+"[^"]*")?\)/u' => '$1',
        '/<((?:https?:\/\/|mailto:)[^<>\s]+)>/u' => '$1',
        // "**" also without a partner: other mail programs write "** bold **"
        '/(?<!\\\\)(?:\*\*|~~)/u' => '',
        // the rest only in pairs around whole words: "Schüler*innen", "max_m" and "geht`s" stay
        '/(?<![\\\\`\p{L}\p{N}])(`+)([^`]{1,500})\1(?!`)/u' => '$2',
        '/(?<![\\\\*\p{L}\p{N}])\*(?=[^\s*])([^*]{1,500})(?<=[^\s\\\\])\*(?![*\p{L}\p{N}])/u' => '$1',
        '/(?<![\\\\_\p{L}\p{N}])(__?)(?=[^\s_])((?:[^_]|(?<=[\p{L}\p{N}])_(?=[\p{L}\p{N}])){1,500})(?<=[^\s\\\\])\1(?![_\p{L}\p{N}])/u' => '$2',
        // characters the editor escapes
        '/\\\\([\\\\`*_\[\]~])/u' => '$1',
    ];

    /** Markdown and line breaks reduced to running text; plain text (emails, PDFs) passes nearly unchanged. */
    public static function plain(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        foreach (self::MARKDOWN as $pattern => $replacement) {
            // null on invalid UTF-8: rather show the text as it is than nothing
            $text = preg_replace($pattern, $replacement, $text) ?? $text;
        }

        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }

    /**
     * Null when none of the words occurs. The first word counts most: it is looked for before the others.
     *
     * @param list<string> $words
     */
    public static function around(string $text, array $words, int $length = 160, int $before = 50): ?string
    {
        $hit = null;
        foreach ($words as $i => $word) {
            $position = '' === $word ? false : mb_stripos($text, $word);
            if (false !== $position && (null === $hit || $position < $hit)) {
                $hit = $position;
            }
            if (0 === $i && null !== $hit) {
                break;
            }
        }
        if (null === $hit) {
            return null;
        }
        $start = max(0, $hit - $before);
        if ($start > 0) {
            // begin after a space so no word is cut
            $space = mb_strpos($text, ' ', $start);
            $start = false !== $space && $space < $hit ? $space + 1 : $start;
        }

        return ($start > 0 ? '…' : '').mb_substr($text, $start, $length).($start + $length < mb_strlen($text) ? '…' : '');
    }

    /**
     * Escaped HTML with the words marked.
     *
     * @param list<string> $words
     */
    public static function mark(string $text, array $words): string
    {
        $words = array_filter($words, static fn (string $w): bool => '' !== $w);
        if ([] === $words) {
            return htmlspecialchars($text, \ENT_QUOTES);
        }
        // longest first: "Schulweg" before "Schule"
        usort($words, static fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));
        $pattern = '/('.implode('|', array_map(static fn (string $w): string => preg_quote($w, '/'), $words)).')/iu';
        $html = '';
        foreach (preg_split($pattern, $text, -1, \PREG_SPLIT_DELIM_CAPTURE) ?: [$text] as $i => $part) {
            $part = htmlspecialchars($part, \ENT_QUOTES);
            $html .= 1 === $i % 2 ? '<mark class="search-mark">'.$part.'</mark>' : $part;
        }

        return $html;
    }
}
