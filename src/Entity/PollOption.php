<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\PollKind;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/**
 * Answer option of a poll; for date finding with start (and end).
 */
#[ORM\Entity]
class PollOption
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private int $position = 0;

    #[ORM\Column(length: 200)]
    private string $label = '';

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $startsAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $endsAt = null;

    /** Elections: "abstention" instead of a candidate (only on its own, not counted as a vote for anybody) */
    #[ORM\Column(options: ['default' => false])]
    private bool $abstention = false;

    /** Sign-ups: maximum number of people (null = any) */
    #[ORM\Column(nullable: true)]
    private ?int $capacity = null;

    /** @var Collection<int, PollAnswer> */
    #[ORM\OneToMany(targetEntity: PollAnswer::class, mappedBy: 'option', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $answers;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'options')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Poll $poll,
    ) {
        $this->answers = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPoll(): Poll
    {
        return $this->poll;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): static
    {
        $this->position = $position;

        return $this;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function setLabel(string $label): static
    {
        $this->label = mb_substr(trim($label), 0, 200);

        return $this;
    }

    public function getStartsAt(): ?\DateTimeImmutable
    {
        return $this->startsAt;
    }

    public function getEndsAt(): ?\DateTimeImmutable
    {
        return $this->endsAt;
    }

    public function setPeriod(\DateTimeImmutable $startsAt, ?\DateTimeImmutable $endsAt): static
    {
        $this->startsAt = $startsAt;
        $this->endsAt = $endsAt;

        return $this;
    }

    /** @return Collection<int, PollAnswer> */
    public function getAnswers(): Collection
    {
        return $this->answers;
    }

    public function addAnswer(PollAnswer $answer): static
    {
        if (!$this->answers->contains($answer)) {
            $this->answers->add($answer);
        }

        return $this;
    }

    public function removeAnswer(PollAnswer $answer): static
    {
        $this->answers->removeElement($answer);

        return $this;
    }

    public function isAbstention(): bool
    {
        return $this->abstention;
    }

    public function setAbstention(bool $abstention): static
    {
        $this->abstention = $abstention;

        return $this;
    }

    public function getCapacity(): ?int
    {
        return $this->capacity;
    }

    public function setCapacity(?int $capacity): static
    {
        $this->capacity = null === $capacity ? null : max(1, min(999, $capacity));

        return $this;
    }

    /** Sign-ups: the maximum is reached. */
    public function isFull(): bool
    {
        return null !== $this->capacity && $this->getScore() >= $this->capacity;
    }

    /**
     * Number of "yes" (or selected) answers; for rankings the points: first place of n options gives n points,
     * the last one 1 (Borda count); for points polls the points given.
     */
    public function getScore(): int
    {
        if (PollKind::Points === $this->poll->getKind()) {
            return array_sum($this->answers->map(static fn (PollAnswer $a): int => max(0, $a->getValue()))->toArray());
        }
        if (PollKind::Ranking === $this->poll->getKind()) {
            $count = \count($this->poll->getOptions());

            return array_sum($this->answers->map(static fn (PollAnswer $a): int => max(0, $count + 1 - $a->getValue()))->toArray());
        }

        return $this->answers->filter(static fn (PollAnswer $a): bool => PollAnswer::YES === $a->getValue())->count();
    }

    /** Rankings: average place (null without answers). */
    public function getAverageRank(): ?float
    {
        if (PollKind::Ranking !== $this->poll->getKind() || $this->answers->isEmpty()) {
            return null;
        }

        return array_sum($this->answers->map(static fn (PollAnswer $a): int => $a->getValue())->toArray()) / $this->answers->count();
    }

    /** Number of "maybe" answers (date finding only). */
    public function getMaybeCount(): int
    {
        return $this->answers->filter(static fn (PollAnswer $a): bool => PollAnswer::MAYBE === $a->getValue())->count();
    }

    /** Answer of a person in an open poll (null = no / not selected). */
    public function getAnswerOf(User $user): ?int
    {
        foreach ($this->answers as $answer) {
            $voter = $answer->getBallot()?->getUser();
            if (null !== $voter && ($voter === $user || (null !== $user->getId() && $voter->getId() === $user->getId()))) {
                return $answer->getValue();
            }
        }

        return null;
    }

    /**
     * Names of people who answered with the given value (open polls only).
     *
     * @return list<string>
     */
    public function getVoterNames(int $value = PollAnswer::YES): array
    {
        $names = [];
        foreach ($this->answers as $answer) {
            $voter = $answer->getBallot()?->getUser();
            if (null !== $voter && $answer->getValue() === $value) {
                $names[] = $voter->getName();
            }
        }
        sort($names);

        return $names;
    }
}
