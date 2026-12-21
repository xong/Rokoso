<?php

declare(strict_types=1);

namespace App\Poll;

use App\Entity\CalendarItem;
use App\Entity\Poll;
use App\Entity\PollAnswer;
use App\Entity\PollBallot;
use App\Entity\PollOption;
use App\Entity\Resolution;
use App\Entity\User;
use App\Enum\CalendarItemType;
use App\Enum\NotificationType;
use App\Enum\PollKind;
use App\Locale\Locales;
use App\Meeting\MeetingService;
use App\Notification\NotificationCenter;
use App\Repository\ResolutionRepository;
use App\Security\Voter\PollVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Creating, voting and closing polls. Only create() flushes (the poll needs an id for the notification link).
 */
final readonly class PollService
{
    public function __construct(
        private EntityManagerInterface $em,
        private ResolutionRepository $resolutions,
        private MeetingService $meetings,
        private NotificationCenter $notifications,
        private UrlGeneratorInterface $urls,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * Adds the options: yes/no/abstain for decisions, the given labels for choices, the given slots for date finding.
     *
     * @param list<string>                                                   $labels
     * @param list<array{0: \DateTimeImmutable, 1: \DateTimeImmutable|null}> $slots
     */
    public function create(Poll $poll, array $labels, array $slots, User $actor): void
    {
        if (PollKind::Decision === $poll->getKind()) {
            $labels = array_map(fn (string $key): string => $this->translator->trans($key),
                ['resolution.votes_yes', 'resolution.votes_no', 'resolution.votes_abstain']);
        }
        if (PollKind::Schedule === $poll->getKind()) {
            foreach ($slots as [$start, $end]) {
                $poll->addOption(new PollOption($poll)->setLabel($start->format('d.m.Y H:i'))->setPeriod($start, $end));
            }
        } else {
            foreach ($labels as $label) {
                $option = new PollOption($poll);
                // sign-ups: "Kuchen backen [3]" = at most three people
                if (PollKind::Signup === $poll->getKind() && 1 === preg_match('/^(.+?)\s*\[(\d{1,3})\]$/u', $label, $m)) {
                    [$label, $option] = [$m[1], $option->setCapacity((int) $m[2])];
                }
                $poll->addOption($option->setLabel($label));
            }
            if (PollKind::Election === $poll->getKind()) {
                $poll->addOption(new PollOption($poll)->setLabel($this->translator->trans('poll.election.abstain'))->setAbstention(true));
            }
        }
        $this->em->persist($poll);
        $this->em->flush();
        $this->notifications->notify($poll->getEligible(), NotificationType::Poll, $poll->getTitle(),
            $this->urls->generate('poll_show', ['id' => $poll->getId()]), $actor, [PollVoter::VIEW, $poll]);
    }

    /**
     * Reminds everybody who may vote and has not yet: 24 hours before the deadline (once, via refKey) or on request of a manager.
     *
     * @return int number of people reminded
     */
    public function remind(Poll $poll, ?User $actor = null, ?string $refKey = null): int
    {
        return \count($this->notifications->notify($poll->getMissingVoters(), NotificationType::PollReminder, $poll->getTitle(),
            $this->urls->generate('poll_show', ['id' => $poll->getId()]), $actor, [PollVoter::VIEW, $poll], $refKey));
    }

    /**
     * Stores the answers of a person, replacing earlier ones in open polls.
     *
     * @param array<int, int> $answers option id => PollAnswer::YES|MAYBE (missing = no / not selected), for rankings => place (1 = first)
     *
     * @return bool false if the input is invalid (nothing selected where required, several where only one is allowed)
     */
    public function vote(Poll $poll, User $user, array $answers, ?string $reason = null): bool
    {
        if (!$this->isValid($poll, $answers, $user)) {
            return false;
        }
        if ($this->lacksReason($poll, $answers, $reason)) {
            return false;
        }

        $ballot = $poll->getBallot($user);
        if (null === $ballot) {
            $poll->addBallot($ballot = new PollBallot($poll, $user));
            $this->em->persist($ballot);
        } elseif ($poll->isSecret()) {
            return false;
        } else {
            $ballot->touch();
            foreach ($poll->getOptions() as $option) {
                foreach ($option->getAnswers()->toArray() as $answer) {
                    if ($answer->getBallot() === $ballot) {
                        $option->removeAnswer($answer);
                        $this->em->remove($answer);
                    }
                }
            }
        }
        // secret polls: no reason, it would reveal the vote
        $ballot->setReason($poll->isSecret() ? null : $reason);
        foreach ($answers as $id => $value) {
            $option = $poll->getOption($id);
            if (null !== $option) {
                $option->addAnswer($answer = new PollAnswer($option, $poll->isSecret() ? null : $ballot, $value));
                $this->em->persist($answer);
            }
        }

        return true;
    }

    /**
     * Decisions with a required reason for "No": true if "No" is chosen without one.
     *
     * @param array<int, int> $answers
     */
    public function lacksReason(Poll $poll, array $answers, ?string $reason): bool
    {
        $no = $poll->getNoOption();

        return $poll->isReasonForNo() && null !== $no && isset($answers[(int) $no->getId()]) && '' === trim((string) $reason);
    }

    /**
     * @param array<int, int> $answers
     */
    private function isValid(Poll $poll, array &$answers, User $user): bool
    {
        if (PollKind::Points === $poll->getKind()) {
            // whole points, at least one and at most the budget in total
            $answers = array_filter($answers, static fn (int $points, int $id): bool => null !== $poll->getOption($id) && $points > 0, \ARRAY_FILTER_USE_BOTH);
            $total = array_sum($answers);

            return $total >= 1 && $total <= $poll->getPoints();
        }
        if (PollKind::Signup === $poll->getKind()) {
            // nothing = sign off everywhere; a full option only for who is already in
            $answers = array_filter($answers, static fn (int $value, int $id): bool => null !== $poll->getOption($id) && PollAnswer::YES === $value, \ARRAY_FILTER_USE_BOTH);
            foreach (array_keys($answers) as $id) {
                $option = $poll->getOption($id);
                if (null !== $option && $option->isFull() && PollAnswer::YES !== $option->getAnswerOf($user)) {
                    return false;
                }
            }

            return true;
        }
        if (PollKind::Ranking === $poll->getKind()) {
            // every option exactly one place, each place once
            $count = \count($poll->getOptions());
            $answers = array_filter($answers, static fn (int $place, int $id): bool => null !== $poll->getOption($id) && $place >= 1 && $place <= $count, \ARRAY_FILTER_USE_BOTH);

            return \count($answers) === $count && \count(array_unique($answers)) === $count;
        }
        $answers = array_filter($answers, static fn (int $value, int $id): bool => null !== $poll->getOption($id)
            && (PollAnswer::YES === $value || (PollAnswer::MAYBE === $value && PollKind::Schedule === $poll->getKind())), \ARRAY_FILTER_USE_BOTH);
        if (PollKind::Schedule === $poll->getKind()) {
            return true;
        }
        if (PollKind::Election === $poll->getKind()) {
            $abstention = $poll->getAbstentionOption();
            if (null !== $abstention && isset($answers[(int) $abstention->getId()])) {
                return 1 === \count($answers);
            }

            return \count($answers) >= 1 && \count($answers) <= $poll->getSeats();
        }

        return 0 !== \count($answers) && ($poll->isMultiple() || 1 === \count($answers));
    }

    /**
     * Elections with a tie at the last seat: a new election among the tied candidates for the open seats, with the
     * same rules and place (meeting, project, topic). Its result completes the original election.
     */
    public function runoff(Poll $poll, User $actor): Poll
    {
        $runoff = new Poll($poll->getOrganization(), $actor)
            ->setKind(PollKind::Election)
            ->setTitle($this->translator->trans('poll.election.runoff_title', ['%title%' => $poll->getTitle()], locale: Locales::APP))
            ->setDescription($poll->getDescription())
            ->setSeats($poll->getOpenSeats())
            ->setMultiple($poll->getOpenSeats() > 1)
            ->setSecret($poll->isSecret())
            ->setVotingOnly($poll->isVotingOnly())
            ->setDeadline($poll->getDeadline() > new \DateTimeImmutable() ? $poll->getDeadline() : null)
            ->setProject($poll->getProject())
            ->setMeeting($poll->getMeeting())
            ->setAgendaItem($poll->getAgendaItem())
            ->setTopic($poll->getTopic())
            ->setCommunityTopic($poll->getCommunityTopic());
        $poll->setRunoff($runoff);
        $this->create($runoff, array_map(static fn (PollOption $o): string => $o->getLabel(), $poll->getTied()), [], $actor);

        return $runoff;
    }

    /**
     * Elections with a tie at the last seat: the lot (random_int, cryptographically secure) picks the winners of the
     * open seats among the tied candidates; who drew it and when is recorded for the protocol.
     */
    public function drawLot(Poll $poll, User $actor): void
    {
        $tied = $poll->getTied();
        $winners = [];
        for ($i = 0; $i < $poll->getOpenSeats() && [] !== $tied; ++$i) {
            $pick = random_int(0, \count($tied) - 1);
            $winners[] = (int) $tied[$pick]->getId();
            array_splice($tied, $pick, 1);
        }
        $poll->drawLot($winners, $actor);
    }

    /**
     * Ends the poll. Circular resolutions are recorded in the resolution register; for date finding the
     * chosen slot becomes the meeting date or a new calendar event.
     */
    public function close(Poll $poll, User $actor, ?PollOption $chosen = null): void
    {
        $poll->close();
        if ($poll->isCircular() && null === $poll->getResolution()) {
            [$yes, $no, $abstain] = array_map(static fn (PollOption $o): int => $o->getScore(), $poll->getOptions()) + [0, 0, 0];
            $today = new \DateTimeImmutable('today');
            $resolution = new Resolution($poll->getOrganization(), $actor)
                ->setNumber($this->resolutions->nextNumber($poll->getOrganization(), (int) $today->format('Y')))
                ->setTitle($poll->getTitle())
                ->setText($poll->getDescription() ?? $poll->getTitle())
                ->setDecidedOn($today)
                ->setAdopted($yes > $no)
                ->setVotesYes($yes)->setVotesNo($no)->setVotesAbstain($abstain)
                ->setProject($poll->getProject())
                ->setAgendaItem($poll->getAgendaItem());
            $this->em->persist($resolution);
            $poll->setResolution($resolution);
        }
        if (PollKind::Schedule === $poll->getKind() && null !== $chosen && null !== $chosen->getStartsAt()) {
            $meeting = $poll->getMeeting();
            if (null !== $meeting) {
                $duration = null === $meeting->getEndsAt() ? null : $meeting->getEndsAt()->getTimestamp() - $meeting->getStartsAt()->getTimestamp();
                $meeting->setStartsAt($chosen->getStartsAt())
                    ->setEndsAt($chosen->getEndsAt() ?? (null === $duration ? null : $chosen->getStartsAt()->modify('+'.$duration.' seconds')));
                $poll->choose($chosen, $this->meetings->syncCalendar($meeting));
            } else {
                $event = new CalendarItem($actor)->setType(CalendarItemType::Event)->setTitle($poll->getTitle())
                    ->setStartsAt($chosen->getStartsAt())->setEndsAt($chosen->getEndsAt())
                    ->setOrganization($poll->getOrganization())->setProject($poll->getProject())
                    ->setDescription($poll->getDescription());
                foreach ($poll->getBallots() as $ballot) {
                    if (null !== $chosen->getAnswerOf($ballot->getUser())) {
                        $event->addParticipant($ballot->getUser());
                    }
                }
                $this->em->persist($event);
                $poll->choose($chosen, $event);
            }
        }
    }
}
