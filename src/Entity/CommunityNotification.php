<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\CommunityNotificationType;
use App\Repository\CommunityNotificationRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Notification in the public forum (bell in the forum header, optionally by email via app:notify).
 */
#[ORM\Entity(repositoryClass: CommunityNotificationRepository::class)]
#[ORM\Index(name: 'community_notification_unread', columns: ['member_id', 'read_at'])]
class CommunityNotification
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $readAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $emailedAt = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private CommunityMember $member,
        #[ORM\Column(length: 20, enumType: CommunityNotificationType::class)]
        private CommunityNotificationType $type,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private CommunityPost $post,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(onDelete: 'SET NULL')]
        private ?CommunityMember $actor = null,
    ) {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getMember(): CommunityMember
    {
        return $this->member;
    }

    public function getType(): CommunityNotificationType
    {
        return $this->type;
    }

    public function getPost(): CommunityPost
    {
        return $this->post;
    }

    public function getTopic(): CommunityTopic
    {
        return $this->post->getTopic();
    }

    public function getActor(): ?CommunityMember
    {
        return $this->actor;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function isRead(): bool
    {
        return null !== $this->readAt;
    }

    public function markRead(): static
    {
        $this->readAt ??= new \DateTimeImmutable();

        return $this;
    }

    public function isEmailed(): bool
    {
        return null !== $this->emailedAt;
    }

    public function markEmailed(): static
    {
        $this->emailedAt = new \DateTimeImmutable();

        return $this;
    }
}
