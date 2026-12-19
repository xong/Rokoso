<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\MeetingAnswer;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Answer of a member to a meeting before it takes place: coming, not coming, unsure or sending the deputy.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(columns: ['meeting_id', 'user_id'])]
class MeetingResponse
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** Name of the deputy who comes instead (free text: deputies are often contacts without an account). */
    #[ORM\Column(length: 120, nullable: true)]
    #[Assert\Length(max: 120)]
    private ?string $deputy = null;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'responses')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Meeting $meeting,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private User $user,
        #[ORM\Column(length: 10, enumType: MeetingAnswer::class)]
        private MeetingAnswer $answer,
    ) {
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getMeeting(): Meeting
    {
        return $this->meeting;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getAnswer(): MeetingAnswer
    {
        return $this->answer;
    }

    public function setAnswer(MeetingAnswer $answer): static
    {
        $this->answer = $answer;
        $this->updatedAt = new \DateTimeImmutable();

        return $this;
    }

    public function getDeputy(): ?string
    {
        return $this->deputy;
    }

    public function setDeputy(?string $deputy): static
    {
        $deputy = null === $deputy ? null : trim($deputy);
        $this->deputy = null === $deputy || '' === $deputy ? null : mb_substr($deputy, 0, 120);

        return $this;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
