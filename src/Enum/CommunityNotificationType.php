<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Notifications of the public forum (bell in the forum, optionally by email).
 */
enum CommunityNotificationType: string
{
    /** Someone answered one of my posts or in my topic */
    case Reply = 'reply';
    case Mention = 'mention';
    case Quote = 'quote';
    case Like = 'like';
    /** New post in a topic I watch */
    case Posted = 'posted';
    /** My post was marked as the solution */
    case Solution = 'solution';
    /** My post was approved by the moderation */
    case Approved = 'approved';

    public function icon(): string
    {
        return match ($this) {
            self::Reply => 'lucide:reply',
            self::Mention => 'lucide:at-sign',
            self::Quote => 'lucide:quote',
            self::Like => 'lucide:heart',
            self::Posted => 'lucide:message-square',
            self::Solution => 'lucide:circle-check',
            self::Approved => 'lucide:shield-check',
        };
    }

    /** Likes only show up in the forum, never by email. */
    public function isMailed(): bool
    {
        return self::Like !== $this;
    }
}
