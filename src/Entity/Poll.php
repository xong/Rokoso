<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\PollKind;
use App\Repository\PollRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Vote or date finding within an organization, optionally attached to a meeting, agenda item, forum topic or project.
 * Secret polls store only who has voted (ballot), the answers have no link to the person.
 */
#[ORM\Entity(repositoryClass: PollRepository::class)]
class Poll
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 200)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 200)]
    private string $title = '';

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Assert\Length(max: 10000)]
    private ?string $description = null;

    #[ORM\Column(length: 20, enumType: PollKind::class)]
    private PollKind $kind = PollKind::Decision;

    /** Choice polls: several options may be selected */
    #[ORM\Column]
    private bool $multiple = false;

    /** Elections: number of seats (= candidates each ballot may mark) */
    #[ORM\Column(options: ['default' => 1])]
    private int $seats = 1;

    /** Points: budget per person to distribute across the options */
    #[ORM\Column(options: ['default' => 10])]
    private int $points = 10;

    #[ORM\Column]
    private bool $secret = false;

    /** Decisions: a "No" needs a reason (like Loomio's required reasons for disagreement); never in secret polls */
    #[ORM\Column(options: ['default' => false])]
    private bool $reasonForNo = false;

    /** Offered as a template when creating a new poll in the same organization (title, kind, options, settings) */
    #[ORM\Column(options: ['default' => false])]
    private bool $template = false;

    /** Only members with voting right may vote */
    #[ORM\Column]
    private bool $votingOnly = false;

    /** Circular resolution: closing a decision poll records a resolution */
    #[ORM\Column]
    private bool $circular = false;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $deadline = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $closedAt = null;

    /** Last reminder of the managers to those who have not voted (at most every few hours) */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $remindedAt = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Project $project = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    private ?Meeting $meeting = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?AgendaItem $agendaItem = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    private ?ForumTopic $topic = null;

    /** Internal topic of the forum (also the one a topic of the former internal forum was taken over to) */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?CommunityTopic $communityTopic = null;

    /** Result of a circular resolution */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Resolution $resolution = null;

    /** Date chosen when closing a schedule poll */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?CalendarItem $calendarItem = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $chosenStartsAt = null;

    /** Elections: run-off for a tie at the last seat (a new election among the tied candidates). */
    #[ORM\OneToOne(targetEntity: self::class, inversedBy: 'runoffOf')]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Poll $runoff = null;

    #[ORM\OneToOne(targetEntity: self::class, mappedBy: 'runoff')]
    private ?Poll $runoffOf = null;

    /**
     * Elections: options that won the remaining seats by lot after a tie (ids of PollOption).
     *
     * @var list<int>|null
     */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $lotWinners = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lotDrawnAt = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?User $lotDrawnBy = null;

    /** People who were allowed to vote when the poll was closed (for the protocol). */
    #[ORM\Column(nullable: true)]
    private ?int $eligibleCount = null;

    /** @var Collection<int, PollOption> */
    #[ORM\OneToMany(targetEntity: PollOption::class, mappedBy: 'poll', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => \SortDirection::Ascending, 'id' => \SortDirection::Ascending])]
    private Collection $options;

    /** @var Collection<int, PollBallot> */
    #[ORM\OneToMany(targetEntity: PollBallot::class, mappedBy: 'poll', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['createdAt' => \SortDirection::Ascending])]
    private Collection $ballots;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Organization $organization,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private User $createdBy,
    ) {
        $this->options = new ArrayCollection();
        $this->ballots = new ArrayCollection();
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOrganization(): Organization
    {
        return $this->organization;
    }

    public function setOrganization(Organization $organization): static
    {
        $this->organization = $organization;

        return $this;
    }

    public function getCreatedBy(): User
    {
        return $this->createdBy;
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

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = '' === trim((string) $description) ? null : $description;

        return $this;
    }

    public function getKind(): PollKind
    {
        return $this->kind;
    }

    public function setKind(PollKind $kind): static
    {
        $this->kind = $kind;

        return $this;
    }

    public function isMultiple(): bool
    {
        return (PollKind::Choice === $this->kind && $this->multiple) || (PollKind::Election === $this->kind && $this->seats > 1) || PollKind::Signup === $this->kind;
    }

    public function getSeats(): int
    {
        return PollKind::Election === $this->kind ? $this->seats : 1;
    }

    public function setSeats(int $seats): static
    {
        $this->seats = max(1, min(50, $seats));

        return $this;
    }

    public function getPoints(): int
    {
        return $this->points;
    }

    public function setPoints(int $points): static
    {
        $this->points = max(1, min(100, $points));

        return $this;
    }

    public function setMultiple(bool $multiple): static
    {
        $this->multiple = $multiple;

        return $this;
    }

    public function isSecret(): bool
    {
        // date finding and sign-ups are about who: always open
        return !\in_array($this->kind, [PollKind::Schedule, PollKind::Signup], true) && $this->secret;
    }

    public function setSecret(bool $secret): static
    {
        $this->secret = $secret;

        return $this;
    }

    public function isReasonForNo(): bool
    {
        return PollKind::Decision === $this->kind && !$this->isSecret() && $this->reasonForNo;
    }

    public function setReasonForNo(bool $reasonForNo): static
    {
        $this->reasonForNo = $reasonForNo;

        return $this;
    }

    public function isTemplate(): bool
    {
        return $this->template;
    }

    public function setTemplate(bool $template): static
    {
        $this->template = $template;

        return $this;
    }

    /**
     * Copies title, description, kind and settings of a template into this new poll.
     *
     * @return list<string> option labels for the form ("Label [n]" for sign-ups with a maximum; without abstention and dates)
     */
    public function copyFrom(self $source): array
    {
        $this->setTitle($source->getTitle())->setDescription($source->getDescription())->setKind($source->getKind())
            ->setMultiple($source->isMultiple())->setSeats($source->getSeats())->setPoints($source->getPoints())
            ->setSecret($source->secret)->setVotingOnly($source->isVotingOnly())->setCircular($source->isCircular())
            ->setReasonForNo($source->reasonForNo);
        if (\in_array($source->getKind(), [PollKind::Decision, PollKind::Schedule], true)) {
            return [];
        }

        return array_values(array_map(
            static fn (PollOption $o): string => $o->getLabel().(null !== $o->getCapacity() ? ' ['.$o->getCapacity().']' : ''),
            array_filter($source->getOptions(), static fn (PollOption $o): bool => !$o->isAbstention()),
        ));
    }

    /** Decisions: the "No" option (created second, after "Yes") */
    public function getNoOption(): ?PollOption
    {
        return PollKind::Decision === $this->kind ? ($this->getOptions()[1] ?? null) : null;
    }

    public function isVotingOnly(): bool
    {
        return $this->votingOnly;
    }

    public function setVotingOnly(bool $votingOnly): static
    {
        $this->votingOnly = $votingOnly;

        return $this;
    }

    public function isCircular(): bool
    {
        return PollKind::Decision === $this->kind && $this->circular;
    }

    public function setCircular(bool $circular): static
    {
        $this->circular = $circular;

        return $this;
    }

    public function getDeadline(): ?\DateTimeImmutable
    {
        return $this->deadline;
    }

    public function setDeadline(?\DateTimeImmutable $deadline): static
    {
        $this->deadline = $deadline;

        return $this;
    }

    public function getClosedAt(): ?\DateTimeImmutable
    {
        return $this->closedAt;
    }

    public function getRemindedAt(): ?\DateTimeImmutable
    {
        return $this->remindedAt;
    }

    public function setRemindedAt(?\DateTimeImmutable $remindedAt): static
    {
        $this->remindedAt = $remindedAt;

        return $this;
    }

    /** Managers may remind again after six hours. */
    public function canRemind(\DateTimeImmutable $now = new \DateTimeImmutable()): bool
    {
        return !$this->isEnded() && (null === $this->remindedAt || $this->remindedAt <= $now->modify('-6 hours'));
    }

    /**
     * People who may vote and have not yet.
     *
     * @return list<User>
     */
    public function getMissingVoters(): array
    {
        return array_values(array_filter($this->getEligible(), fn (User $user): bool => !$this->hasVoted($user)));
    }

    public function close(): static
    {
        $this->closedAt ??= new \DateTimeImmutable();
        $this->eligibleCount ??= \count($this->getEligible());

        return $this;
    }

    public function reopen(): static
    {
        $this->closedAt = null;

        return $this;
    }

    /** Closed manually or deadline passed: no more votes. */
    public function isEnded(): bool
    {
        return null !== $this->closedAt || (null !== $this->deadline && $this->deadline <= new \DateTimeImmutable());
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

    public function getMeeting(): ?Meeting
    {
        return $this->meeting;
    }

    public function setMeeting(?Meeting $meeting): static
    {
        $this->meeting = $meeting;

        return $this;
    }

    public function getAgendaItem(): ?AgendaItem
    {
        return $this->agendaItem;
    }

    public function setAgendaItem(?AgendaItem $agendaItem): static
    {
        $this->agendaItem = $agendaItem;
        if (null !== $agendaItem) {
            $this->meeting = $agendaItem->getMeeting();
        }

        return $this;
    }

    public function getTopic(): ?ForumTopic
    {
        return $this->topic;
    }

    public function setTopic(?ForumTopic $topic): static
    {
        $this->topic = $topic;

        return $this;
    }

    public function getCommunityTopic(): ?CommunityTopic
    {
        return $this->communityTopic;
    }

    public function setCommunityTopic(?CommunityTopic $communityTopic): static
    {
        $this->communityTopic = $communityTopic;

        return $this;
    }

    public function getResolution(): ?Resolution
    {
        return $this->resolution;
    }

    public function setResolution(?Resolution $resolution): static
    {
        $this->resolution = $resolution;

        return $this;
    }

    public function getCalendarItem(): ?CalendarItem
    {
        return $this->calendarItem;
    }

    public function getChosenStartsAt(): ?\DateTimeImmutable
    {
        return $this->chosenStartsAt;
    }

    public function choose(PollOption $option, ?CalendarItem $calendarItem): static
    {
        $this->chosenStartsAt = $option->getStartsAt();
        $this->calendarItem = $calendarItem;

        return $this;
    }

    /** @return list<PollOption> */
    public function getOptions(): array
    {
        return array_values($this->options->toArray());
    }

    public function addOption(PollOption $option): static
    {
        if (!$this->options->contains($option)) {
            $option->setPosition($this->options->count());
            $this->options->add($option);
        }

        return $this;
    }

    public function getOption(int $id): ?PollOption
    {
        foreach ($this->options as $option) {
            if ($option->getId() === $id) {
                return $option;
            }
        }

        return null;
    }

    /** @return Collection<int, PollBallot> */
    public function getBallots(): Collection
    {
        return $this->ballots;
    }

    public function addBallot(PollBallot $ballot): static
    {
        if (!$this->ballots->contains($ballot)) {
            $this->ballots->add($ballot);
        }

        return $this;
    }

    public function getBallot(User $user): ?PollBallot
    {
        foreach ($this->ballots as $ballot) {
            $voter = $ballot->getUser();
            if ($voter === $user || (null !== $user->getId() && $voter->getId() === $user->getId())) {
                return $ballot;
            }
        }

        return null;
    }

    public function hasVoted(User $user): bool
    {
        return null !== $this->getBallot($user);
    }

    /**
     * People who may vote: members of the organization, with voting right if required.
     *
     * @return list<User>
     */
    public function getEligible(): array
    {
        return $this->votingOnly ? $this->organization->getVotingMembers() : $this->organization->getMembers();
    }

    public function isEligible(User $user): bool
    {
        $membership = $this->organization->getMembership($user);

        return null !== $membership && (!$this->votingOnly || $membership->hasVotingRight());
    }

    /** Highest yes count (points for rankings) of all options (to highlight the leaders); abstention does not count. */
    public function getTopScore(): int
    {
        $max = 0;
        foreach ($this->options as $option) {
            if (!$option->isAbstention()) {
                $max = max($max, $option->getScore());
            }
        }

        return $max;
    }

    /**
     * Options without the abstention, highest score first (ties keep their order).
     *
     * @return list<PollOption>
     */
    public function getRanked(): array
    {
        $options = array_values(array_filter($this->options->toArray(), static fn (PollOption $o): bool => !$o->isAbstention()));
        usort($options, static fn (PollOption $a, PollOption $b): int => [$b->getScore(), $a->getPosition()] <=> [$a->getScore(), $b->getPosition()]);

        return $options;
    }

    /**
     * Elections: the candidates on the seats – the most votes, at least one. A tie at the last seat leaves the tied
     * seats open ({@see self::hasTieForLastSeat()}) until a run-off or the lot decides.
     *
     * @return list<PollOption>
     */
    public function getElected(): array
    {
        if (PollKind::Election !== $this->kind) {
            return [];
        }
        $elected = $this->getClearlyElected();
        if (null !== $this->lotWinners) {
            foreach ($this->lotWinners as $id) {
                $option = $this->getOption($id);
                if (null !== $option) {
                    $elected[] = $option;
                }
            }
        } elseif (null !== $this->runoff && $this->runoff->isEnded() && !$this->runoff->hasTieForLastSeat()) {
            // winners of the run-off by label (the run-off has its own options)
            foreach ($this->runoff->getElected() as $winner) {
                foreach ($this->getTied() as $option) {
                    if ($option->getLabel() === $winner->getLabel()) {
                        $elected[] = $option;
                    }
                }
            }
        }

        return $elected;
    }

    /**
     * Elections: candidates elected without any tie – everybody with more votes than the tied candidates.
     *
     * @return list<PollOption>
     */
    public function getClearlyElected(): array
    {
        $ranked = array_values(array_filter($this->getRanked(), static fn (PollOption $o): bool => $o->getScore() > 0));
        $elected = \array_slice($ranked, 0, $this->seats);
        if ($this->isTied()) {
            $last = end($elected);
            $elected = array_values(array_filter($elected, static fn (PollOption $o): bool => false !== $last && $o->getScore() > $last->getScore()));
        }

        return $elected;
    }

    /**
     * Elections: the candidates tied for the last seat(s), empty without a tie.
     *
     * @return list<PollOption>
     */
    public function getTied(): array
    {
        if (!$this->isTied()) {
            return [];
        }
        $ranked = array_values(array_filter($this->getRanked(), static fn (PollOption $o): bool => $o->getScore() > 0));
        $score = $ranked[$this->seats - 1]->getScore();

        return array_values(array_filter($ranked, static fn (PollOption $o): bool => $o->getScore() === $score));
    }

    /** Elections: seats that the tie leaves open. */
    public function getOpenSeats(): int
    {
        return $this->isTied() ? $this->seats - \count($this->getClearlyElected()) : 0;
    }

    /** Elections: the last seat is tied and neither a lot nor a finished run-off has decided it yet. */
    public function hasTieForLastSeat(): bool
    {
        return $this->isTied() && null === $this->lotWinners && !(null !== $this->runoff && $this->runoff->isEnded() && !$this->runoff->hasTieForLastSeat());
    }

    /** Elections: the votes are tied at the last seat (decided or not). */
    public function isTied(): bool
    {
        if (PollKind::Election !== $this->kind) {
            return false;
        }
        $ranked = array_values(array_filter($this->getRanked(), static fn (PollOption $o): bool => $o->getScore() > 0));

        return \count($ranked) > $this->seats && $ranked[$this->seats - 1]->getScore() === $ranked[$this->seats]->getScore();
    }

    public function getRunoff(): ?Poll
    {
        return $this->runoff;
    }

    public function setRunoff(Poll $runoff): static
    {
        $this->runoff = $runoff;

        return $this;
    }

    public function getRunoffOf(): ?Poll
    {
        return $this->runoffOf;
    }

    /** @return list<int> */
    public function getLotWinners(): array
    {
        return $this->lotWinners ?? [];
    }

    public function getLotDrawnAt(): ?\DateTimeImmutable
    {
        return $this->lotDrawnAt;
    }

    public function getLotDrawnBy(): ?User
    {
        return $this->lotDrawnBy;
    }

    /** @param list<int> $winners */
    public function drawLot(array $winners, User $by): static
    {
        $this->lotWinners = $winners;
        $this->lotDrawnAt = new \DateTimeImmutable();
        $this->lotDrawnBy = $by;

        return $this;
    }

    public function getEligibleCount(): int
    {
        return $this->eligibleCount ?? \count($this->getEligible());
    }

    public function getAbstentionOption(): ?PollOption
    {
        return $this->options->findFirst(static fn (int $k, PollOption $o): bool => $o->isAbstention());
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
