<?php

declare(strict_types=1);

namespace App\Notification;

use App\Calendar\CalendarService;
use App\Calendar\Occurrence;
use App\Entity\CalendarItem;
use App\Entity\User;
use App\Enum\CalendarItemType;
use App\Repository\CalendarItemRepository;
use App\Repository\MeetingRepository;
use App\Repository\PollRepository;
use App\Repository\ResolutionRepository;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * What lies ahead in the next seven days, for the weekly email: dates, meetings, own open tasks, votes still missing and resolutions to follow up.
 */
final readonly class WeekAhead
{
    private const int LIMIT = 10;

    public function __construct(
        private CalendarService $calendar,
        private CalendarItemRepository $items,
        private MeetingRepository $meetings,
        private PollRepository $polls,
        private ResolutionRepository $resolutions,
        private UrlGeneratorInterface $urls,
    ) {
    }

    /**
     * @return array{events: list<array{title: string, date: \DateTimeImmutable, url: string}>, meetings: list<array{title: string, date: \DateTimeImmutable, url: string}>, tasks: list<array{title: string, date: ?\DateTimeImmutable, url: string}>, polls: list<array{title: string, date: ?\DateTimeImmutable, url: string}>, followups: list<array{title: string, date: ?\DateTimeImmutable, url: string}>}
     */
    public function for(User $user, \DateTimeImmutable $now): array
    {
        $until = $now->setTime(0, 0)->modify('+7 days');
        $url = fn (string $route, array $params): string => $this->urls->generate($route, $params, UrlGeneratorInterface::ABSOLUTE_URL);

        $events = array_values(array_filter(
            $this->calendar->occurrences($user, $now, $until),
            static fn (Occurrence $o): bool => CalendarItemType::Task !== $o->item->getType() && !$o->isCancelled(),
        ));
        $meetings = array_filter(
            $this->meetings->findForUser($user, withCancelled: false),
            static fn ($m): bool => $m->getStartsAt() >= $now && $m->getStartsAt() < $until,
        );
        $tasks = array_filter(
            $this->items->findTasks($user, true, withDone: false),
            // overdue or due this week; tasks without a date stay on "Today"
            static fn (CalendarItem $t): bool => null !== $t->getStartsAt() && $t->getStartsAt() < $until,
        );

        return [
            'events' => \array_slice(array_map(static fn (Occurrence $o): array => [
                'title' => $o->getTitle(),
                'date' => $o->start,
                'url' => $url('calendar_item_show', ['id' => $o->item->getId()] + ($o->item->isRecurring() ? ['date' => $o->getDay()] : [])),
            ], $events), 0, self::LIMIT),
            'meetings' => \array_slice(array_values(array_map(static fn ($m): array => [
                'title' => $m->getTitle(),
                'date' => $m->getStartsAt(),
                'url' => $url('meeting_show', ['id' => $m->getId()]),
            ], $meetings)), 0, self::LIMIT),
            'tasks' => \array_slice(array_values(array_map(static fn (CalendarItem $t): array => [
                'title' => $t->getTitle(),
                'date' => $t->getStartsAt(),
                'url' => $url('calendar_item_show', ['id' => $t->getId()]),
            ], $tasks)), 0, self::LIMIT),
            'polls' => \array_slice(array_map(static fn ($p): array => [
                'title' => $p->getTitle(),
                'date' => $p->getDeadline(),
                'url' => $url('poll_show', ['id' => $p->getId()]),
            ], $this->polls->findAwaitingVote($user)), 0, self::LIMIT),
            // resolutions whose implementation should be checked (overdue included)
            'followups' => \array_slice(array_map(static fn ($r): array => [
                'title' => $r->getNumber().' '.$r->getTitle(),
                'date' => $r->getFollowUpOn(),
                'url' => $url('resolution_show', ['id' => $r->getId()]),
            ], $this->resolutions->findFollowUps($user, $until)), 0, self::LIMIT),
        ];
    }

    /** @param array<string, list<mixed>> $week */
    public static function isEmpty(array $week): bool
    {
        return [] === array_merge(...array_values($week));
    }
}
