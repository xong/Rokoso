<?php

declare(strict_types=1);

namespace App\Community;

use App\Entity\CommunityMember;
use App\Entity\CommunityTopic;
use App\Entity\Organization;
use App\Entity\PublicSettings;

/**
 * One forum of an account on the overview: numbers and a few topics to read.
 */
final readonly class ForumSummary
{
    /**
     * @param list<CommunityTopic> $topics
     */
    public function __construct(
        public PublicSettings $settings,
        public CommunityMember $member,
        public int $new = 0,
        public int $unread = 0,
        public int $notifications = 0,
        public array $topics = [],
    ) {
    }

    public function getOrganization(): Organization
    {
        return $this->settings->getOrganization();
    }

    public function getSlug(): string
    {
        return (string) $this->settings->getSlug();
    }

    /** Something to look at: new or unread topics or unread notifications */
    public function getTotal(): int
    {
        return $this->new + $this->unread + $this->notifications;
    }
}
