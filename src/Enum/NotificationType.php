<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Reason for a notification; the text is "notification.type.<value>" with %actor% and %subject%.
 */
enum NotificationType: string
{
    case Assigned = 'assigned';
    case Mentioned = 'mentioned';
    case Comment = 'comment';
    case Topic = 'topic';
    case Post = 'post';
    case Due = 'due';
    case Poll = 'poll';
    /** Poll ends soon (24 h, or reminder of its managers) and the recipient has not voted yet */
    case PollReminder = 'poll_reminder';
    case Contact = 'contact';
    case Confidential = 'confidential';
    case Invitation = 'invitation';
    /** Somebody asks to join via the join link (to the admins) */
    case JoinRequest = 'join_request';
    /** Election result of a facility reported on the public page (to the admins) */
    case FacilityReport = 'facility_report';
    case Message = 'message';
    case Meeting = 'meeting';
    /** Date or place of an announced meeting changed */
    case MeetingChanged = 'meeting_changed';
    case MeetingCancelled = 'meeting_cancelled';
    case Acknowledge = 'acknowledge';
    /** Contact request or assigned email unanswered for three days (`WaitingRequests`). */
    case Waiting = 'waiting';
    /** An email of the recipient could not be sent, or a mail server reported it as undeliverable */
    case Undelivered = 'undelivered';

    public function label(): string
    {
        return 'notification.type.'.$this->value;
    }

    public function pushCategory(): PushCategory
    {
        return match ($this) {
            self::Assigned => PushCategory::Assigned,
            self::Mentioned => PushCategory::Mentioned,
            self::Comment => PushCategory::Comment,
            self::Topic, self::Post, self::Acknowledge => PushCategory::Forum,
            self::Due => PushCategory::Due,
            self::Poll, self::PollReminder => PushCategory::Poll,
            self::Contact, self::FacilityReport, self::Waiting => PushCategory::Contact,
            self::Confidential => PushCategory::Confidential,
            self::Invitation, self::JoinRequest => PushCategory::Invitation,
            self::Message => PushCategory::Message,
            self::Meeting, self::MeetingChanged, self::MeetingCancelled => PushCategory::Meeting,
            self::Undelivered => PushCategory::Undelivered,
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Assigned => 'lucide:user-check',
            self::Mentioned => 'lucide:at-sign',
            self::Comment => 'lucide:message-circle',
            self::Topic, self::Post => 'lucide:messages-square',
            self::Due => 'lucide:alarm-clock',
            self::Poll, self::PollReminder => 'lucide:vote',
            self::Contact => 'lucide:inbox',
            self::FacilityReport => 'lucide:clipboard-list',
            self::Confidential => 'lucide:lock',
            self::Invitation, self::JoinRequest => 'lucide:user-plus',
            self::Message => 'lucide:mail',
            self::Meeting, self::MeetingChanged => 'lucide:calendar-check',
            self::MeetingCancelled => 'lucide:calendar-x',
            self::Acknowledge => 'lucide:book-check',
            self::Waiting => 'lucide:hourglass',
            self::Undelivered => 'lucide:circle-alert',
        };
    }
}
