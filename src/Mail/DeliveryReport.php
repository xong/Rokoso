<?php

declare(strict_types=1);

namespace App\Mail;

/**
 * Delivery report of a mail server ("Undelivered Mail Returned to Sender").
 */
final readonly class DeliveryReport
{
    /**
     * @param list<array{address: string, action: string, reason: string}> $recipients action: failed, delayed, delivered, relayed or expanded
     */
    public function __construct(
        public array $recipients,
        /** Message-ID and subject of the mail the report is about */
        public ?string $originalMessageId = null,
        public ?string $originalSubject = null,
    ) {
    }
}
