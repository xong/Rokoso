<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * A member's answer to a meeting invitation, given before the meeting.
 */
enum MeetingAnswer: string
{
    case Yes = 'yes';
    case Deputy = 'deputy';
    case Maybe = 'maybe';
    case No = 'no';

    public function label(): string
    {
        return 'meeting.rsvp.answer.'.$this->value;
    }

    /** Status the attendance list is prefilled with on the day of the meeting. */
    public function attendance(): ?AttendanceStatus
    {
        return match ($this) {
            self::Yes => AttendanceStatus::Present,
            self::Deputy, self::No => AttendanceStatus::Excused,
            self::Maybe => null,
        };
    }
}
