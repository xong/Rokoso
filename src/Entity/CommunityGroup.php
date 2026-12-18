<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\CommunityGroupVisibility;
use App\Repository\CommunityGroupRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Closed group of the public forum (e.g. parents of one class): its own category that only the group's
 * members read. The leadership invites by link and confirms requests; the forum moderation only sees
 * posts that were reported.
 */
#[ORM\Entity(repositoryClass: CommunityGroupRepository::class)]
class CommunityGroup
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 20, enumType: CommunityGroupVisibility::class)]
    private CommunityGroupVisibility $visibility = CommunityGroupVisibility::Hidden;

    /** Members may share the invitation links, not only the leadership */
    #[ORM\Column]
    private bool $membersInvite = false;

    #[ORM\Column]
    private int $memberCount = 0;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /** Read-only (no new posts); deleted by the retention after a while */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $archivedAt = null;

    public function __construct(
        #[ORM\OneToOne]
        #[ORM\JoinColumn(nullable: false, unique: true, onDelete: 'CASCADE')]
        #[Assert\Valid]
        private CommunityCategory $category,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(onDelete: 'SET NULL')]
        private ?CommunityMember $createdBy = null,
    ) {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCategory(): CommunityCategory
    {
        return $this->category;
    }

    public function getOrganization(): Organization
    {
        return $this->category->getOrganization();
    }

    public function getName(): string
    {
        return $this->category->getName();
    }

    public function getDescription(): ?string
    {
        return $this->category->getDescription();
    }

    public function getVisibility(): CommunityGroupVisibility
    {
        return $this->visibility;
    }

    public function setVisibility(CommunityGroupVisibility $visibility): static
    {
        $this->visibility = $visibility;

        return $this;
    }

    public function isListed(): bool
    {
        return CommunityGroupVisibility::Listed === $this->visibility;
    }

    public function isMembersInvite(): bool
    {
        return $this->membersInvite;
    }

    public function setMembersInvite(bool $membersInvite): static
    {
        $this->membersInvite = $membersInvite;

        return $this;
    }

    public function getMemberCount(): int
    {
        return $this->memberCount;
    }

    public function setMemberCount(int $memberCount): static
    {
        $this->memberCount = $memberCount;

        return $this;
    }

    public function getCreatedBy(): ?CommunityMember
    {
        return $this->createdBy;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getArchivedAt(): ?\DateTimeImmutable
    {
        return $this->archivedAt;
    }

    public function isArchived(): bool
    {
        return null !== $this->archivedAt;
    }

    public function setArchived(bool $archived): static
    {
        $this->archivedAt = $archived ? ($this->archivedAt ?? new \DateTimeImmutable()) : null;

        return $this;
    }
}
