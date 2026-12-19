<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\CommunityPostRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Post in a topic of the public forum (Markdown). Numbered per topic (#post-3); pending posts wait for approval,
 * hidden posts (reports or moderation) are collapsed, deleted posts only leave a note.
 */
#[ORM\Entity(repositoryClass: CommunityPostRepository::class)]
#[ORM\Index(name: 'community_post_number', columns: ['topic_id', 'number'])]
class CommunityPost
{
    public const int MAX_LENGTH = 20000;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private int $number = 0;

    #[ORM\Column(type: 'text')]
    #[Assert\NotBlank]
    #[Assert\Length(min: 2, max: self::MAX_LENGTH)]
    private string $body = '';

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $editedAt = null;

    /** Number of the post this one answers */
    #[ORM\Column(nullable: true)]
    private ?int $replyTo = null;

    #[ORM\Column]
    private int $likeCount = 0;

    #[ORM\Column]
    private bool $pending = false;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $hiddenAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $deletedAt = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private CommunityTopic $topic,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(onDelete: 'SET NULL')]
        private ?CommunityMember $author,
    ) {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTopic(): CommunityTopic
    {
        return $this->topic;
    }

    public function getAuthor(): ?CommunityMember
    {
        return $this->author;
    }

    public function getNumber(): int
    {
        return $this->number;
    }

    /** Taken over from the internal forum: keeps the times. */
    public function importFrom(\DateTimeImmutable $createdAt, ?\DateTimeImmutable $editedAt): static
    {
        $this->createdAt = $createdAt;
        $this->editedAt = $editedAt;

        return $this;
    }

    public function setNumber(int $number): static
    {
        $this->number = $number;

        return $this;
    }

    public function isFirst(): bool
    {
        return 1 === $this->number;
    }

    public function getBody(): string
    {
        return $this->body;
    }

    public function setBody(?string $body): static
    {
        $this->body = trim(str_replace("\r\n", "\n", (string) $body));

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getEditedAt(): ?\DateTimeImmutable
    {
        return $this->editedAt;
    }

    public function markEdited(): static
    {
        $this->editedAt = new \DateTimeImmutable();

        return $this;
    }

    public function getReplyTo(): ?int
    {
        return $this->replyTo;
    }

    public function setReplyTo(?int $replyTo): static
    {
        $this->replyTo = $replyTo;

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

    public function isPending(): bool
    {
        return $this->pending;
    }

    public function setPending(bool $pending): static
    {
        $this->pending = $pending;

        return $this;
    }

    public function isHidden(): bool
    {
        return null !== $this->hiddenAt;
    }

    public function setHidden(bool $hidden): static
    {
        $this->hiddenAt = $hidden ? ($this->hiddenAt ?? new \DateTimeImmutable()) : null;

        return $this;
    }

    public function isDeleted(): bool
    {
        return null !== $this->deletedAt;
    }

    public function setDeleted(bool $deleted): static
    {
        $this->deletedAt = $deleted ? new \DateTimeImmutable() : null;

        return $this;
    }

    /** Counts for the topic: approved, not deleted (hidden posts still count, they are only collapsed). */
    public function isVisible(): bool
    {
        return !$this->pending && null === $this->deletedAt;
    }

    /** Plain start of the text for lists, mails and search results. */
    public function getExcerpt(int $length = 200): string
    {
        // backslashes: escaped Markdown characters from the rich text editor; "_" inside words stays (@max_m)
        $text = (string) preg_replace(['/^>.*$/m', '/!?\[([^\]]*)\]\([^)]*\)/', '/[*`#>~\\\\]+|(?<![\p{L}\p{N}])_+|_+(?![\p{L}\p{N}])/u', '/\s+/'], ['', '$1', '', ' '], $this->body);
        $text = trim($text);

        return mb_strlen($text) > $length ? rtrim(mb_substr($text, 0, $length)).'…' : $text;
    }

    /** First line of a quote: author and link to the post (the composer script quotes selections with it). */
    public function quoteHeader(string $url): string
    {
        $name = null === $this->author ? '' : '**@'.$this->author->getUsername().'** ';

        return '> '.$name.'[schrieb]('.$url.'):';
    }

    /** The whole text as Markdown quote with author and link. */
    public function quote(string $url, ?string $text = null): string
    {
        $lines = array_map(static fn (string $line): string => '> '.$line, explode("\n", trim(str_replace("\r\n", "\n", $text ?? $this->body))));

        return $this->quoteHeader($url)."\n".implode("\n", $lines);
    }
}
