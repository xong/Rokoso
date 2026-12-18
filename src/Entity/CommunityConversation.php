<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\CommunityConversationRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Private conversation between forum profiles of one forum (two or more people). Only its participants read it;
 * the moderation sees a message only when it is reported.
 */
#[ORM\Entity(repositoryClass: CommunityConversationRepository::class)]
#[ORM\Index(name: 'community_conversation_last', columns: ['organization_id', 'last_message_at'])]
class CommunityConversation
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 200, nullable: true)]
    #[Assert\Length(max: 200)]
    private ?string $subject = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private \DateTimeImmutable $lastMessageAt;

    /** @var Collection<int, CommunityConversationMember> */
    #[ORM\OneToMany(targetEntity: CommunityConversationMember::class, mappedBy: 'conversation', cascade: ['persist'])]
    private Collection $participants;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Organization $organization,
    ) {
        $this->createdAt = new \DateTimeImmutable();
        $this->lastMessageAt = $this->createdAt;
        $this->participants = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOrganization(): Organization
    {
        return $this->organization;
    }

    public function getSubject(): ?string
    {
        return $this->subject;
    }

    public function setSubject(?string $subject): static
    {
        $this->subject = null === $subject || '' === trim($subject) ? null : trim($subject);

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getLastMessageAt(): \DateTimeImmutable
    {
        return $this->lastMessageAt;
    }

    public function touch(\DateTimeImmutable $at): static
    {
        $this->lastMessageAt = $at;

        return $this;
    }

    public function addParticipant(CommunityMember $member): CommunityConversationMember
    {
        $participant = new CommunityConversationMember($this, $member);
        $this->participants->add($participant);

        return $participant;
    }

    /**
     * Everybody who ever took part, also those who left (their names stay above the messages).
     *
     * @return list<CommunityConversationMember>
     */
    public function getParticipants(): array
    {
        return array_values($this->participants->toArray());
    }

    /** @return list<CommunityConversationMember> */
    public function getActiveParticipants(): array
    {
        return array_values(array_filter($this->getParticipants(), static fn (CommunityConversationMember $p): bool => !$p->hasLeft() && !$p->getMember()->isDeleted()));
    }

    public function participant(CommunityMember $member): ?CommunityConversationMember
    {
        foreach ($this->participants as $participant) {
            if ($participant->getMember()->getId() === $member->getId()) {
                return $participant;
            }
        }

        return null;
    }
}
