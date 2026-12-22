<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Plain-language cause of a mail server's error message, shown next to the original English text.
 * Status codes: RFC 3463 (e.g. "5.1.1" = no such mailbox).
 */
enum DeliveryHint: string
{
    case Login = 'login';
    case Connection = 'connection';
    case Sender = 'sender';
    case UnknownRecipient = 'unknown_recipient';
    case UnknownDomain = 'unknown_domain';
    case MailboxFull = 'mailbox_full';
    case TooLarge = 'too_large';
    case Unreachable = 'unreachable';
    case Rejected = 'rejected';

    /**
     * Error while handing a mail over to the SMTP server of the own mailbox.
     */
    public static function fromSendError(string $error): ?self
    {
        return match (true) {
            1 === preg_match('/authenticat|\b53[05]\b|\b5\.7\.8\b/i', $error) => self::Login,
            1 === preg_match('/connection (to|with|could|refused|timed)|unable to connect|could not (open|connect)|getaddrinfo|starttls|certificate/i', $error) => self::Connection,
            1 === preg_match('/sender address rejected|not owned by|not allowed to send|send ?as|relay(ing)? (access )?denied|\b553\b/i', $error) => self::Sender,
            default => self::fromReport($error),
        };
    }

    /**
     * Reason given in a delivery report, i.e. by the server of the recipient.
     */
    public static function fromReport(string $reason): ?self
    {
        return match (true) {
            1 === preg_match('/\b5\.2\.2\b|quota|mailbox (is )?full|over ?limit/i', $reason) => self::MailboxFull,
            1 === preg_match('/\b5\.(2\.3|3\.4)\b|too (large|big)|size (limit|exceed)/i', $reason) => self::TooLarge,
            1 === preg_match('/\b5\.(1\.2|4\.4)\b|(host|domain)( name)? not found|nxdomain/i', $reason) => self::UnknownDomain,
            1 === preg_match('/\b5\.1\.(0|1|3|6|10)\b|(user|recipient|mailbox|address)( address)?( rejected)?:? ?(is )?(unknown|not found|does not exist|unavailable)|unknown (user|recipient)|no such (user|recipient|mailbox)|undeliverable address/i', $reason) => self::UnknownRecipient,
            1 === preg_match('/\b[45]\.7\.\d+\b|spam|blocked|blacklist|blocklist|policy|spf|dkim|dmarc/i', $reason) => self::Rejected,
            1 === preg_match('/\b[45]\.4\.\d+\b|timed out|connection refused|temporarily/i', $reason) => self::Unreachable,
            default => null,
        };
    }

    /** The settings of the mailbox are the cause: the next mail will fail as well. */
    public function isAccountProblem(): bool
    {
        return \in_array($this, [self::Login, self::Connection, self::Sender], true);
    }

    public function label(): string
    {
        return 'mail.delivery.hint.'.$this->value;
    }
}
