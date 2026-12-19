<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * How a person wants to receive notifications by email.
 */
enum NotificationEmail: string
{
    case Instant = 'instant';
    case Daily = 'daily';
    /** Mondays: notifications of the week plus what lies ahead (only for accounts, not for forum profiles). */
    case Weekly = 'weekly';
    case Off = 'off';

    public function label(): string
    {
        return 'notification.email.'.$this->value;
    }

    /**
     * Modes of the public forums (no weekly summary there).
     *
     * @return list<self>
     */
    public static function forumCases(): array
    {
        return [self::Instant, self::Daily, self::Off];
    }
}
