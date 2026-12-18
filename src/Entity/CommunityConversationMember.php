<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Participant of a private conversation with own read state. Leaving keeps the row (name above own messages),
 * but the conversation disappears from the list and sends nothing anymore.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'community_conversation_member_unique', columns: ['conversation_id', 'member_id'])]
class CommunityConversationMember
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** Last opened */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $readAt = null;

    /** First message not read yet arrived then; null = everything read (seconds are enough, unlike comparing two times) */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $unreadSince = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $leftAt = null;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'participants')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private CommunityConversation $conversation,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private CommunityMember $member,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getConversation(): CommunityConversation
    {
        return $this->conversation;
    }

    public function getMember(): CommunityMember
    {
        return $this->member;
    }

    public function getReadAt(): ?\DateTimeImmutable
    {
        return $this->readAt;
    }

    public function markRead(\DateTimeImmutable $at): static
    {
        $this->readAt = $at;
        $this->unreadSince = null;

        return $this;
    }

    public function getUnreadSince(): ?\DateTimeImmutable
    {
        return $this->unreadSince;
    }

    /** A new message arrived; keeps the time of the first one not read */
    public function markUnread(\DateTimeImmutable $at): static
    {
        $this->unreadSince ??= $at;

        return $this;
    }

    public function isUnread(): bool
    {
        return null !== $this->unreadSince;
    }

    public function hasLeft(): bool
    {
        return null !== $this->leftAt;
    }

    public function leave(): static
    {
        $this->leftAt = new \DateTimeImmutable();

        return $this;
    }

    public function rejoin(): static
    {
        $this->leftAt = null;

        return $this;
    }
}
