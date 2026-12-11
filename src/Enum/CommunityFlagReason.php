<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Why a post was reported to the moderation.
 */
enum CommunityFlagReason: string
{
    case OffTopic = 'off_topic';
    case Inappropriate = 'inappropriate';
    case Spam = 'spam';
    case Other = 'other';

    public function label(): string
    {
        return 'community.flag.reason.'.$this->value;
    }

    public function help(): string
    {
        return 'community.flag.reason.'.$this->value.'_help';
    }
}
