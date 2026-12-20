<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\AcknowledgementRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * A member confirmed having read a topic ("zur Kenntnis genommen").
 */
#[ORM\Entity(repositoryClass: AcknowledgementRepository::class)]
#[ORM\UniqueConstraint(name: 'acknowledgement_forum', columns: ['user_id', 'forum_topic_id'])]
#[ORM\UniqueConstraint(name: 'acknowledgement_community', columns: ['user_id', 'community_topic_id'])]
class Acknowledgement
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    private ?ForumTopic $forumTopic = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    private ?CommunityTopic $communityTopic = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private User $user,
        Acknowledgeable $topic,
    ) {
        if ($topic instanceof ForumTopic) {
            $this->forumTopic = $topic;
        } elseif ($topic instanceof CommunityTopic) {
            $this->communityTopic = $topic;
        }
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getTopic(): ?Acknowledgeable
    {
        return $this->forumTopic ?? $this->communityTopic;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
