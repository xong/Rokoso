<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Message in a private conversation of the forum. A report shows it (and only it) to the forum moderation.
 */
#[ORM\Entity]
#[ORM\Index(name: 'community_message_reported', columns: ['reported_at', 'reviewed_at'])]
class CommunityMessage
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $deletedAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $reportedAt = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?CommunityMember $reportedBy = null;

    #[ORM\Column(length: 1000, nullable: true)]
    #[Assert\Length(max: 1000)]
    private ?string $reportReason = null;

    /** The moderation has looked at the report */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $reviewedAt = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private CommunityConversation $conversation,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(onDelete: 'SET NULL')]
        private ?CommunityMember $author,
        #[ORM\Column(type: 'text')]
        private string $body,
    ) {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getConversation(): CommunityConversation
    {
        return $this->conversation;
    }

    public function getAuthor(): ?CommunityMember
    {
        return $this->author;
    }

    public function getBody(): string
    {
        return $this->body;
    }

    /** Plain text start for the list of conversations (Markdown and quotes removed) */
    public function getExcerpt(int $length = 120): string
    {
        $text = trim((string) preg_replace(['/^>.*$/m', '/!?\[([^\]]*)\]\([^)]*\)/', '/[*`#>~\\\\]+|(?<![\p{L}\p{N}])_+|_+(?![\p{L}\p{N}])/u', '/\s+/'], ['', '$1', '', ' '], $this->body));

        return mb_strlen($text) > $length ? rtrim(mb_substr($text, 0, $length)).'…' : $text;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function isDeleted(): bool
    {
        return null !== $this->deletedAt;
    }

    /** Removed by the moderation: the text goes, a note stays in its place */
    public function delete(): static
    {
        $this->deletedAt = new \DateTimeImmutable();
        $this->body = '';

        return $this;
    }

    public function report(CommunityMember $by, ?string $reason): static
    {
        $this->reportedAt = new \DateTimeImmutable();
        $this->reportedBy = $by;
        $this->reportReason = null === $reason || '' === trim($reason) ? null : mb_substr(trim($reason), 0, 1000);
        $this->reviewedAt = null;

        return $this;
    }

    public function isReported(): bool
    {
        return null !== $this->reportedAt;
    }

    public function getReportedAt(): ?\DateTimeImmutable
    {
        return $this->reportedAt;
    }

    public function getReportedBy(): ?CommunityMember
    {
        return $this->reportedBy;
    }

    public function getReportReason(): ?string
    {
        return $this->reportReason;
    }

    public function markReviewed(): static
    {
        $this->reviewedAt = new \DateTimeImmutable();

        return $this;
    }

    public function isReviewed(): bool
    {
        return null !== $this->reviewedAt;
    }
}
