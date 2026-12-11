<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\CommunityFlagReason;
use Doctrine\ORM\Mapping as ORM;

/**
 * Report of a post to the moderation; open until a moderator decides (agree = hide/delete, disagree = keep).
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'community_flag_unique', columns: ['post_id', 'member_id'])]
class CommunityFlag
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 1000, nullable: true)]
    private ?string $message = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $resolvedAt = null;

    /** true = report was right, false = rejected */
    #[ORM\Column(nullable: true)]
    private ?bool $agreed = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private CommunityPost $post,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private CommunityMember $member,
        #[ORM\Column(length: 20, enumType: CommunityFlagReason::class)]
        private CommunityFlagReason $reason,
    ) {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPost(): CommunityPost
    {
        return $this->post;
    }

    public function getMember(): CommunityMember
    {
        return $this->member;
    }

    public function getReason(): CommunityFlagReason
    {
        return $this->reason;
    }

    public function getMessage(): ?string
    {
        return $this->message;
    }

    public function setMessage(?string $message): static
    {
        $this->message = null === $message || '' === trim($message) ? null : mb_substr(trim($message), 0, 1000);

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function isResolved(): bool
    {
        return null !== $this->resolvedAt;
    }

    public function isAgreed(): ?bool
    {
        return $this->agreed;
    }

    public function resolve(bool $agreed): static
    {
        $this->resolvedAt = new \DateTimeImmutable();
        $this->agreed = $agreed;

        return $this;
    }
}
