<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\CommunityAccess;
use App\Repository\CommunityTopicRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Topic of the public forum; the first post opens it. Counters are kept up to date by CommunityPosting.
 * A topic whose first post still waits for approval is "pending" and only visible to its author and the moderation.
 */
#[ORM\Entity(repositoryClass: CommunityTopicRepository::class)]
#[ORM\Index(name: 'community_topic_last_post', columns: ['last_post_at'])]
class CommunityTopic implements Acknowledgeable
{
    use AcknowledgeableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 200)]
    #[Assert\NotBlank]
    #[Assert\Length(min: 5, max: 200)]
    private string $title = '';

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private \DateTimeImmutable $lastPostAt;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?CommunityMember $lastPoster = null;

    /** Visible posts including the first one */
    #[ORM\Column]
    private int $postCount = 0;

    /** Highest number of a visible post – the "unread" count compares against it */
    #[ORM\Column]
    private int $highestNumber = 0;

    /** Last number handed out (also for pending or deleted posts) */
    #[ORM\Column]
    private int $lastNumber = 0;

    #[ORM\Column]
    private int $views = 0;

    #[ORM\Column]
    private int $likeCount = 0;

    #[ORM\Column]
    private bool $pinned = false;

    #[ORM\Column]
    private bool $closed = false;

    #[ORM\Column]
    private bool $pending = false;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?CommunityPost $solution = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $deletedAt = null;

    /** Topic of the former internal forum this one was taken over from (old links redirect here) */
    #[ORM\Column(nullable: true, unique: true)]
    private ?int $legacyTopicId = null;

    /** Project of the organization (only in internal categories, like topics of the former internal forum) */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Project $project = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private CommunityCategory $category,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(onDelete: 'SET NULL')]
        private ?CommunityMember $author,
    ) {
        $this->createdAt = new \DateTimeImmutable();
        $this->lastPostAt = $this->createdAt;
        $this->lastPoster = $author;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCategory(): CommunityCategory
    {
        return $this->category;
    }

    public function getProject(): ?Project
    {
        return $this->project;
    }

    public function setProject(?Project $project): static
    {
        $this->project = $project;

        return $this;
    }

    /** Internal topic: only full members of the organization read it, so it may hold polls, tasks and a project. */
    public function isInternal(): bool
    {
        return CommunityAccess::Organization === $this->category->getAccess();
    }

    public function getLegacyTopicId(): ?int
    {
        return $this->legacyTopicId;
    }

    /** Taken over from the internal forum: keeps the old id and creation time. */
    public function importFrom(int $legacyTopicId, \DateTimeImmutable $createdAt): static
    {
        $this->legacyTopicId = $legacyTopicId;
        $this->createdAt = $createdAt;

        return $this;
    }

    public function setCategory(CommunityCategory $category): static
    {
        $this->category = $category;

        return $this;
    }

    public function getOrganization(): Organization
    {
        return $this->category->getOrganization();
    }

    public function getAuthor(): ?CommunityMember
    {
        return $this->author;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(?string $title): static
    {
        $this->title = trim((string) $title);

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getLastPostAt(): \DateTimeImmutable
    {
        return $this->lastPostAt;
    }

    public function getLastPoster(): ?CommunityMember
    {
        return $this->lastPoster;
    }

    public function setLastPost(\DateTimeImmutable $at, ?CommunityMember $poster): static
    {
        $this->lastPostAt = $at;
        $this->lastPoster = $poster;

        return $this;
    }

    public function getPostCount(): int
    {
        return $this->postCount;
    }

    public function setPostCount(int $postCount): static
    {
        $this->postCount = max(0, $postCount);

        return $this;
    }

    public function getReplyCount(): int
    {
        return max(0, $this->postCount - 1);
    }

    public function getHighestNumber(): int
    {
        return $this->highestNumber;
    }

    public function setHighestNumber(int $highestNumber): static
    {
        $this->highestNumber = $highestNumber;

        return $this;
    }

    public function nextNumber(): int
    {
        return ++$this->lastNumber;
    }

    public function getViews(): int
    {
        return $this->views;
    }

    public function countView(): static
    {
        ++$this->views;

        return $this;
    }

    public function getLikeCount(): int
    {
        return $this->likeCount;
    }

    public function addLikeCount(int $delta): static
    {
        $this->likeCount = max(0, $this->likeCount + $delta);

        return $this;
    }

    public function isPinned(): bool
    {
        return $this->pinned;
    }

    public function setPinned(bool $pinned): static
    {
        $this->pinned = $pinned;

        return $this;
    }

    public function isClosed(): bool
    {
        return $this->closed;
    }

    public function setClosed(bool $closed): static
    {
        $this->closed = $closed;

        return $this;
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

    public function getSolution(): ?CommunityPost
    {
        return $this->solution;
    }

    public function setSolution(?CommunityPost $solution): static
    {
        $this->solution = $solution;

        return $this;
    }

    public function isDeleted(): bool
    {
        return null !== $this->deletedAt;
    }

    public function getDeletedAt(): ?\DateTimeImmutable
    {
        return $this->deletedAt;
    }

    public function setDeleted(bool $deleted): static
    {
        $this->deletedAt = $deleted ? new \DateTimeImmutable() : null;

        return $this;
    }
}
