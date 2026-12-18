<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\CommunityGroupRole;
use App\Enum\CommunityWatch;
use Doctrine\ORM\Mapping as ORM;

/**
 * Membership of a forum profile in a closed group: active or a request that waits for the leadership.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'community_group_member_unique', columns: ['group_id', 'member_id'])]
class CommunityGroupMember
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 10, enumType: CommunityGroupRole::class)]
    private CommunityGroupRole $role = CommunityGroupRole::Member;

    /** Waits for confirmation by the leadership (request or invitation link with approval) */
    #[ORM\Column]
    private bool $pending = false;

    /** Notification level for the whole group; groups start on "watching" like a messenger group */
    #[ORM\Column(length: 10, enumType: CommunityWatch::class)]
    private CommunityWatch $level = CommunityWatch::Watching;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private CommunityGroup $group,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private CommunityMember $member,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(onDelete: 'SET NULL')]
        private ?CommunityMember $invitedBy = null,
    ) {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getGroup(): CommunityGroup
    {
        return $this->group;
    }

    public function getMember(): CommunityMember
    {
        return $this->member;
    }

    public function getInvitedBy(): ?CommunityMember
    {
        return $this->invitedBy;
    }

    public function getRole(): CommunityGroupRole
    {
        return $this->role;
    }

    public function setRole(CommunityGroupRole $role): static
    {
        $this->role = $role;

        return $this;
    }

    public function isOwner(): bool
    {
        return CommunityGroupRole::Owner === $this->role && !$this->pending;
    }

    public function isPending(): bool
    {
        return $this->pending;
    }

    public function setPending(bool $pending): static
    {
        $this->pending = $pending;

        return $this;
    }

    public function isActive(): bool
    {
        return !$this->pending;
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

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
