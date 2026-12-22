<?php

declare(strict_types=1);

namespace App\Entity;

use App\Agent\AgentAware;
use App\Agent\AgentAwareTrait;
use App\Repository\CommentRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Internal note on a message, project, file, contact, task, event or handbook page (statement), visible to everyone who can see
 * the target. Exactly one target relation is set; on statements optionally tied to a paragraph.
 */
#[ORM\Entity(repositoryClass: CommentRepository::class)]
class Comment implements AgentAware
{
    use AgentAwareTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 10000)]
    private string $body = '';

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\ManyToOne(inversedBy: 'comments')]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    private ?Message $message = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    private ?Project $project = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    private ?StoredFile $file = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    private ?Contact $contact = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    private ?WikiPage $wikiPage = null;

    /** Task or event */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    private ?CalendarItem $calendarItem = null;

    /** Paragraph of a statement (index when written, 0-based); null = the text as a whole. */
    #[ORM\Column(nullable: true)]
    private ?int $paragraph = null;

    /** Start of the commented paragraph, to find it again after the text changed. */
    #[ORM\Column(length: 200, nullable: true)]
    private ?string $quote = null;

    private function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(onDelete: 'SET NULL')]
        private ?User $author,
    ) {
        $this->createdAt = new \DateTimeImmutable();
    }

    public static function onMessage(Message $message, ?User $author): self
    {
        $comment = new self($author);
        $comment->message = $message;

        return $comment;
    }

    public static function onProject(Project $project, ?User $author): self
    {
        $comment = new self($author);
        $comment->project = $project;

        return $comment;
    }

    public static function onFile(StoredFile $file, ?User $author): self
    {
        $comment = new self($author);
        $comment->file = $file;

        return $comment;
    }

    public static function onContact(Contact $contact, ?User $author): self
    {
        $comment = new self($author);
        $comment->contact = $contact;

        return $comment;
    }

    public static function onCalendarItem(CalendarItem $item, ?User $author): self
    {
        $comment = new self($author);
        $comment->calendarItem = $item;

        return $comment;
    }

    /**
     * Comment on a page; with $paragraph on one paragraph of it (remembered by index and by its beginning).
     */
    public static function onWikiPage(WikiPage $page, ?User $author, ?int $paragraph = null): self
    {
        $comment = new self($author);
        $comment->wikiPage = $page;
        $text = null === $paragraph ? null : ($page->getParagraphs()[$paragraph] ?? null);
        if (null !== $text) {
            $comment->paragraph = $paragraph;
            $comment->quote = self::quoteOf($text);
        }

        return $comment;
    }

    /** Normalized beginning of a paragraph (whitespace collapsed), as stored in $quote. */
    public static function quoteOf(string $paragraph): string
    {
        return mb_substr(trim((string) preg_replace('/\s+/u', ' ', $paragraph)), 0, 200);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getMessage(): ?Message
    {
        return $this->message;
    }

    public function getProject(): ?Project
    {
        return $this->project;
    }

    public function getFile(): ?StoredFile
    {
        return $this->file;
    }

    public function getContact(): ?Contact
    {
        return $this->contact;
    }

    public function getWikiPage(): ?WikiPage
    {
        return $this->wikiPage;
    }

    public function getCalendarItem(): ?CalendarItem
    {
        return $this->calendarItem;
    }

    public function getParagraph(): ?int
    {
        return $this->paragraph;
    }

    public function getQuote(): ?string
    {
        return $this->quote;
    }

    /** The commented object, for permission checks. */
    public function getTarget(): Message|Project|StoredFile|Contact|WikiPage|CalendarItem
    {
        return $this->message ?? $this->project ?? $this->file ?? $this->contact ?? $this->wikiPage ?? $this->calendarItem ?? throw new \LogicException('Comment without target');
    }

    public function getAuthor(): ?User
    {
        return $this->author;
    }

    public function getBody(): string
    {
        return $this->body;
    }

    public function setBody(?string $body): static
    {
        $this->body = trim((string) $body);

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
