<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Notification level of a person for a forum topic (like Discourse).
 */
enum CommunityWatch: string
{
    /** Notified about every new post */
    case Watching = 'watching';
    /** Unread count in the lists, notified only when mentioned or answered */
    case Tracking = 'tracking';
    /** Notified only when mentioned or answered */
    case Normal = 'normal';
    /** No notifications, not in "unread" */
    case Muted = 'muted';

    public function label(): string
    {
        return 'community.watch.'.$this->value;
    }

    public function help(): string
    {
        return 'community.watch.'.$this->value.'_help';
    }

    public function icon(): string
    {
        return match ($this) {
            self::Watching => 'lucide:bell-ring',
            self::Tracking => 'lucide:eye',
            self::Normal => 'lucide:bell',
            self::Muted => 'lucide:bell-off',
        };
    }
}
