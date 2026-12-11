<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\CommunityWatch;
use Doctrine\ORM\Mapping as ORM;

/**
 * Per member and topic: how far it was read and the notification level.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'community_topic_user_unique', columns: ['topic_id', 'member_id'])]
class CommunityTopicUser
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private int $lastRead = 0;

    #[ORM\Column(length: 10, enumType: CommunityWatch::class)]
    private CommunityWatch $level = CommunityWatch::Normal;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private CommunityTopic $topic,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private CommunityMember $member,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTopic(): CommunityTopic
    {
        return $this->topic;
    }

    public function getMember(): CommunityMember
    {
        return $this->member;
    }

    public function getLastRead(): int
    {
        return $this->lastRead;
    }

    /** Only moves forward. */
    public function read(int $number): static
    {
        $this->lastRead = max($this->lastRead, $number);

        return $this;
    }

    public function getLevel(): CommunityWatch
    {
        return $this->level;
    }

    public function setLevel(CommunityWatch $level): static
    {
        $this->level = $level;

        return $this;
    }

    /** Raises the level (e.g. to "tracking" after posting), never lowers a choice of the person. */
    public function raise(CommunityWatch $level): static
    {
        $order = [CommunityWatch::Muted, CommunityWatch::Normal, CommunityWatch::Tracking, CommunityWatch::Watching];
        if (CommunityWatch::Muted !== $this->level && array_search($level, $order, true) > array_search($this->level, $order, true)) {
            $this->level = $level;
        }

        return $this;
    }
}
