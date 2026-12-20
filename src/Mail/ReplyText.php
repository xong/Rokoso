<?php

declare(strict_types=1);

namespace App\Mail;

/**
 * The new text of an answer by email: everything above the marker line of the notification, the quote header of the
 * mail program ("Am … schrieb …:", "On … wrote:", "-----Original Message-----", a "Von:/From:" block) or the signature.
 */
final class ReplyText
{
    /** Line in notification mails that answers are cut at (all languages contain "##"). */
    public const string MARKER = '##-';

    private const array QUOTE_HEADERS = [
        '/^(am|on|le|el|il|op|w dniu|в|у|dne)\s.{0,200}(schrieb|wrote|a écrit|escribió|ha scritto|schreef|napisał|написал|написав|napsal).{0,120}:$/iu',
        '/^-{2,}\s*(original|ursprüngliche|weitergeleitete|forwarded)/iu',
        '/^_{5,}$/u',
        '/^(von|from|de|da|van|od):\s.+$/iu',
    ];

    public static function extract(string $text, int $max = 20000): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $lines = explode("\n", $text);
        $kept = [];
        foreach ($lines as $i => $line) {
            $trimmed = trim($line);
            if (str_contains($trimmed, self::MARKER) || '-- ' === rtrim($line, "\n") || '--' === $trimmed) {
                break;
            }
            if (self::isQuoteHeader($trimmed, $lines[$i + 1] ?? '')) {
                break;
            }
            $kept[] = $line;
        }
        // a quote at the end ("> …") without header line
        while ([] !== $kept && (str_starts_with(ltrim(end($kept)), '>') || '' === trim(end($kept)))) {
            array_pop($kept);
        }
        $result = trim(implode("\n", $kept));
        // mail programs end each line at ~76 characters; Markdown keeps single line breaks as spaces anyway

        return mb_substr($result, 0, $max);
    }

    /** Plain text of an HTML mail without a text part (rare: mostly mobile mail programs). */
    public static function fromHtml(string $html): string
    {
        // quoted mail in a blockquote (Gmail, Apple Mail, Outlook web) is never part of the answer
        $html = (string) preg_replace('#<blockquote\b.*</blockquote>#is', '', $html);
        $html = (string) preg_replace('#<div[^>]+class="?gmail_quote.*$#is', '', $html);
        $html = (string) preg_replace('#<(br|/p|/div|/li|/h\d)\b[^>]*>#i', "\n", $html);
        $html = (string) preg_replace('#<(style|script|head)\b.*?</\1>#is', '', $html);

        return html_entity_decode(strip_tags($html), \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
    }

    private static function isQuoteHeader(string $line, string $next): bool
    {
        if ('' === $line) {
            return false;
        }
        foreach (self::QUOTE_HEADERS as $pattern) {
            if (preg_match($pattern, $line)) {
                // "Von: Name" only counts when the next line also is a header ("Gesendet:", "Sent:", "An:", "Date:" …)
                return !str_contains($pattern, 'von|from') || (bool) preg_match('/^(gesendet|sent|an|to|datum|date|betreff|subject|envoyé|enviado|inviato|verzonden|wysłano):/iu', trim($next));
            }
        }
        // Gmail wraps a long header line: "Am Mo., 1. Jan. 2027 um 10:00 Uhr schrieb Name <\nmail@example.org>:"
        if (preg_match('/^(am|on)\s/iu', $line) && preg_match('/(schrieb|wrote)\b.{0,120}:$/iu', $line.' '.trim($next))) {
            return true;
        }

        return false;
    }
}
