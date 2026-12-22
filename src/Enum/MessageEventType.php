<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Entries of the message history (Verlauf).
 */
enum MessageEventType: string
{
    case Assigned = 'assigned';
    case Unassigned = 'unassigned';
    /** Before several projects per message: project replaced (history only). */
    case Project = 'project';
    case ProjectAdded = 'project_added';
    case ProjectRemoved = 'project_removed';
    case Done = 'done';
    case Reopened = 'reopened';
    case Snoozed = 'snoozed';
    case Replied = 'replied';
    case Forwarded = 'forwarded';
    case Trashed = 'trashed';
    case Restored = 'restored';
    case Rule = 'rule';
    case Spam = 'spam';
    case NotSpam = 'not_spam';
    case Blocked = 'blocked';
    case SendFailed = 'send_failed';
    /** Delivery report: could not be delivered / still trying (detail = address) */
    case Bounced = 'bounced';
    case Delayed = 'delayed';
    /** The copy for the "sent" folder on the mail server could not be stored. */
    case CopyFailed = 'copy_failed';
    /** Assignment went to the deputy of an absent member (detail = absent member). */
    case Deputy = 'deputy';

    public function label(): string
    {
        return 'mail.event.'.$this->value;
    }
}
