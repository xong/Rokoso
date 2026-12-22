<?php

declare(strict_types=1);

namespace App\Mail;

use ZBateson\MailMimeParser\IMessage;
use ZBateson\MailMimeParser\MailMimeParser;
use ZBateson\MailMimeParser\Message\IMessagePart;

/**
 * Reads delivery reports: the standard format (RFC 3464, "multipart/report") that nearly all servers send,
 * and as a fallback plain texts of a mailer daemon that name the failed addresses (older Exim, qmail).
 */
final readonly class DeliveryReportParser
{
    public function __construct(private MailMimeParser $parser)
    {
    }

    public function parse(IMessage $message): ?DeliveryReport
    {
        $status = null;
        $original = null;
        foreach ($message->getAllParts() as $part) {
            $type = strtolower((string) $part->getContentType(''));
            if (\in_array($type, ['message/delivery-status', 'message/global-delivery-status'], true)) {
                $status ??= $this->content($part);
            } elseif (\in_array($type, ['message/rfc822', 'message/global', 'text/rfc822-headers', 'message/rfc822-headers', 'message/global-headers'], true)) {
                $original ??= $this->content($part);
            }
        }
        $recipients = null === $status ? $this->recipientsFromText($message) : $this->recipientsFromStatus($status);
        if ([] === $recipients) {
            return null;
        }

        $messageId = null;
        $subject = null;
        if (null !== $original) {
            $headers = $this->parser->parse($original, false);
            $messageId = trim((string) $headers->getHeaderValue('message-id', ''), " \t<>");
            $subject = trim((string) $headers->getHeaderValue('subject', ''));
        } elseif (1 === preg_match('/^[ \t>]*Message-ID:\s*<([^<>\s]+)>/im', $this->text($message), $m)) {
            // the returned mail is part of the text
            $messageId = $m[1];
        }

        return new DeliveryReport($recipients, '' === $messageId ? null : $messageId, '' === $subject ? null : $subject);
    }

    /**
     * Groups of header-like lines separated by blank lines: the first one describes the server, the others one recipient each.
     *
     * @return list<array{address: string, action: string, reason: string}>
     */
    private function recipientsFromStatus(string $status): array
    {
        $unfolded = (string) preg_replace('/\r?\n[ \t]+/', ' ', trim($status));
        $recipients = [];
        foreach (preg_split('/\r?\n(?:[ \t]*\r?\n)+/', $unfolded) ?: [] as $group) {
            preg_match_all('/^([A-Za-z-]+):[ \t]*(.*?)\s*$/m', $group, $matches, \PREG_SET_ORDER);
            $fields = [];
            foreach ($matches as $match) {
                $fields[strtolower($match[1])] ??= $match[2];
            }
            // "original" is the address as written, "final" where a forwarding led to
            $address = $this->address($fields['original-recipient'] ?? '') ?? $this->address($fields['final-recipient'] ?? '');
            if (null === $address) {
                continue;
            }
            $reason = self::withoutType($fields['diagnostic-code'] ?? '');
            $recipients[] = [
                'address' => $address,
                'action' => strtolower($fields['action'] ?? 'failed'),
                'reason' => $this->clean('' === $reason ? ($fields['status'] ?? '') : $reason),
            ];
        }

        return $recipients;
    }

    /**
     * @return list<array{address: string, action: string, reason: string}>
     */
    private function recipientsFromText(IMessage $message): array
    {
        $from = strtolower((string) $message->getHeaderValue('from', ''));
        $failed = (string) $message->getHeaderValue('x-failed-recipients', '');
        if ('' === $failed && !str_starts_with($from, 'mailer-daemon@') && !str_starts_with($from, 'postmaster@')) {
            return [];
        }
        $text = $this->text($message);
        $recipients = [];
        foreach (explode(',', $failed) as $value) {
            $address = $this->address($value);
            if (null !== $address) {
                // Exim: the indented address, the reason indented further below it
                $found = preg_match('/^[ \t]+'.preg_quote($address, '/').'[^\n]*\n((?:[ \t]{3,}\S[^\n]*(?:\n|$))+)/im', $text, $m);
                $recipients[] = ['address' => $address, 'action' => 'failed', 'reason' => $this->clean(1 === $found ? $m[1] : '')];
            }
        }
        if ([] === $recipients) {
            // qmail: "<address>:" followed by the reason
            preg_match_all('/^<([^<>\s]+@[^<>\s]+)>:[ \t]*\r?\n?((?:[^\n]*\S[^\n]*(?:\n|$))*)/m', $text, $matches, \PREG_SET_ORDER);
            foreach ($matches as $match) {
                $recipients[] = ['address' => mb_strtolower($match[1]), 'action' => 'failed', 'reason' => $this->clean($match[2])];
            }
        }

        return $recipients;
    }

    /** "rfc822; eva@example.org" */
    private function address(string $value): ?string
    {
        $address = mb_strtolower(trim(self::withoutType($value), " \t\r\n<>"));

        return str_contains($address, '@') && !str_contains($address, ' ') ? $address : null;
    }

    private static function withoutType(string $value): string
    {
        return trim((string) preg_replace('/^[ \t]*[A-Za-z0-9-]+[ \t]*;/', '', $value));
    }

    private function clean(string $reason): string
    {
        return mb_substr(trim((string) preg_replace('/\s+/u', ' ', mb_scrub($reason, 'UTF-8'))), 0, 500);
    }

    private function text(IMessage $message): string
    {
        return (string) $message->getTextContent();
    }

    private function content(IMessagePart $part): string
    {
        return (string) ($part->getBinaryContentStream()?->getContents() ?? $part->getContent());
    }
}
