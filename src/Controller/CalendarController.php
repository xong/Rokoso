<?php

declare(strict_types=1);

namespace App\Controller;

use App\Calendar\CalendarInvitation;
use App\Calendar\CalendarService;
use App\Calendar\Occurrence;
use App\Entity\AgendaItem;
use App\Entity\CalendarItem;
use App\Entity\Comment;
use App\Entity\CommunityTopic;
use App\Entity\Resolution;
use App\Entity\User;
use App\Enum\CalendarItemType;
use App\Enum\Feature;
use App\EventListener\AutosaveListener;
use App\Form\CalendarExceptionFormType;
use App\Form\CalendarItemFormType;
use App\Notification\ActivityNotifier;
use App\Repository\CommentRepository;
use App\Repository\ForumTopicRepository;
use App\Repository\MembershipRepository;
use App\Repository\MessageRepository;
use App\Repository\OrganizationRepository;
use App\Repository\ProjectRepository;
use App\Security\Voter\CalendarItemVoter;
use App\Security\Voter\CommunityTopicVoter;
use App\Security\Voter\ForumVoter;
use App\Security\Voter\MeetingVoter;
use App\Security\Voter\MessageVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/calendar')]
final class CalendarController extends AbstractController
{
    public function __construct(
        private readonly CalendarService $calendar,
        private readonly EntityManagerInterface $em,
        private readonly ProjectRepository $projects,
        private readonly MembershipRepository $memberships,
        private readonly ActivityNotifier $notifier,
    ) {
    }

    /**
     * Start page: mini month (middle column) and the current week (detail). On mobile only the mini month.
     */
    #[Route('', name: 'calendar_month')]
    public function month(Request $request, #[CurrentUser] User $user): Response
    {
        $monday = new \DateTimeImmutable('monday this week')->setTime(0, 0);

        return $this->renderTimeline($request, $user, self::weekDays($monday), 'week', true);
    }

    #[Route('/week/{year<\d{4}>}/{week<\d{1,2}>}', name: 'calendar_week')]
    public function week(Request $request, int $year, int $week, #[CurrentUser] User $user): Response
    {
        $start = new \DateTimeImmutable()->setISODate($year, max(1, min(53, $week)))->setTime(0, 0);

        return $this->renderTimeline($request, $user, self::weekDays($start), 'week');
    }

    #[Route('/day/{date<\d{4}-\d{2}-\d{2}>}', name: 'calendar_day')]
    public function day(Request $request, string $date, #[CurrentUser] User $user): Response
    {
        $day = self::parseDate($date) ?? throw $this->createNotFoundException();

        return $this->renderTimeline($request, $user, [$day], 'day');
    }

    #[Route('/new', name: 'calendar_item_new')]
    public function new(Request $request, #[CurrentUser] User $user, OrganizationRepository $organizations, MessageRepository $messages, ForumTopicRepository $topics): Response
    {
        $item = new CalendarItem($user);
        $date = self::parseDate($request->query->getString('date'));
        if (null !== $date) {
            // a click into the timeline names the time as well
            $time = $request->query->getString('time');
            if (1 === preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $time)) {
                $item->setStartsAt($date->modify($time))->setEndsAt($date->modify($time)->modify('+1 hour'));
            } else {
                $item->setStartsAt($date->setTime(9, 0));
            }
        }
        if ('task' === $request->query->getString('type')) {
            $item->setType(CalendarItemType::Task);
            // Tasks are undated unless a day was chosen
            if (null === $date) {
                $item->setStartsAt(null);
            }
        }
        $item->setOrganization($organizations->findForUser($user, $item->isTask() ? Feature::Tasks : Feature::Calendar)[0] ?? null);
        $project = $this->projects->find($request->query->getInt('project'));
        $source = null;
        // Task from a message or forum topic: title, organization and project are taken over
        $message = $messages->find($request->query->getInt('message'));
        if (null !== $message && $this->isGranted(MessageVoter::VIEW, $message)) {
            $source = $message->getSubject();
            $item->setType(CalendarItemType::Task)->setStartsAt($date?->setTime(9, 0))->setTitle(mb_substr($message->getSubject(), 0, 200))
                ->setSourceMessage($message)->setOrganization($message->getOrganization() ?? $item->getOrganization());
            $project ??= $message->getFirstProject();
        }
        $topic = $topics->find($request->query->getInt('topic'));
        if (null !== $topic && $this->isGranted(ForumVoter::VIEW, $topic)) {
            $source = $topic->getTitle();
            $item->setType(CalendarItemType::Task)->setStartsAt($date?->setTime(9, 0))->setTitle($topic->getTitle())
                ->setSourceTopic($topic)->setOrganization($topic->getOrganization());
            $project ??= $topic->getProject();
        }
        $communityTopic = $this->em->find(CommunityTopic::class, $request->query->getInt('community_topic'));
        if (null !== $communityTopic && $this->isGranted(CommunityTopicVoter::INTERNAL, $communityTopic)) {
            $source = $communityTopic->getTitle();
            $item->setType(CalendarItemType::Task)->setStartsAt($date?->setTime(9, 0))->setTitle(mb_substr($communityTopic->getTitle(), 0, 200))
                ->setSourceCommunityTopic($communityTopic)->setOrganization($communityTopic->getOrganization());
            $project ??= $communityTopic->getProject();
        }
        // Task from the minutes of an agenda item
        $agendaItem = $this->em->find(AgendaItem::class, $request->query->getInt('agenda'));
        if (null !== $agendaItem && $this->isGranted(MeetingVoter::VIEW, $agendaItem)) {
            $source = $agendaItem->getMeeting()->getTitle().' – '.$agendaItem->getTitle();
            $item->setType(CalendarItemType::Task)->setStartsAt($date?->setTime(9, 0))->setTitle($agendaItem->getTitle())
                ->setAgendaItem($agendaItem)->setOrganization($agendaItem->getOrganization());
            $project ??= $agendaItem->getMeeting()->getProject();
        }
        // Task for implementing a resolution
        $resolution = $this->em->find(Resolution::class, $request->query->getInt('resolution'));
        if (null !== $resolution && $this->isGranted(MeetingVoter::VIEW, $resolution)) {
            $source = $resolution->getNumber().' – '.$resolution->getTitle();
            $item->setType(CalendarItemType::Task)->setStartsAt($date?->setTime(9, 0))->setTitle(mb_substr($resolution->getTitle(), 0, 200))
                ->setResolution($resolution)->setOrganization($resolution->getOrganization());
            $project ??= $resolution->getProject();
        }
        if (null !== $project && $this->isGranted('PROJECT_VIEW', $project)) {
            $item->setProject($project)->setOrganization($project->getOrganization());
        }

        return $this->handleForm($request, $user, $item, $organizations, $source);
    }

    #[Route('/item/{id<\d+>}', name: 'calendar_item_show')]
    #[IsGranted(CalendarItemVoter::EDIT, 'item')]
    public function show(Request $request, CalendarItem $item, #[CurrentUser] User $user, CommentRepository $comments): Response
    {
        $date = self::parseDate($request->query->getString('date'));
        $occurrence = null === $date ? null : $this->calendar->occurrenceOn($item, $date);

        return $this->render('calendar/show.html.twig', [
            'item' => $item,
            'occurrence' => $occurrence,
            'comments' => $comments->forTarget($item),
        ] + $this->sidebarContext($request, $user, $date ?? $item->getDate()));
    }

    /** Changes a single occurrence of a series (time, title, location) */
    #[Route('/item/{id<\d+>}/occurrence/{date<\d{4}-\d{2}-\d{2}>}', name: 'calendar_occurrence_edit')]
    #[IsGranted(CalendarItemVoter::EDIT, 'item')]
    public function editOccurrence(Request $request, CalendarItem $item, string $date, #[CurrentUser] User $user): Response
    {
        $occurrence = $this->occurrence($item, $date);
        $exception = $occurrence->exception
            ?? $item->exceptionFor(new \DateTimeImmutable($date))->setStartsAt($occurrence->start)->setEndsAt($item->isTask() ? null : $occurrence->end);
        $form = $this->createForm(CalendarExceptionFormType::class, $exception);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $exception->setCancelled(false);
            $this->em->flush();
            $this->addFlash('success', 'calendar.occurrence.saved');

            return $this->redirectToRoute('calendar_item_show', ['id' => $item->getId(), 'date' => $date]);
        }

        return $this->render('calendar/occurrence.html.twig', ['item' => $item, 'occurrence' => $occurrence, 'form' => $form]
            + $this->sidebarContext($request, $user, $occurrence->start), $form->isSubmitted() ? new Response(null, 422) : null);
    }

    #[Route('/item/{id<\d+>}/occurrence/{date<\d{4}-\d{2}-\d{2}>}/cancel', name: 'calendar_occurrence_cancel', methods: ['POST'])]
    #[IsGranted(CalendarItemVoter::EDIT, 'item')]
    #[IsCsrfTokenValid('calendar-occurrence')]
    public function cancelOccurrence(CalendarItem $item, string $date): Response
    {
        $this->occurrence($item, $date);
        $item->exceptionFor(new \DateTimeImmutable($date))->setCancelled(true);
        $this->em->flush();
        $this->addFlash('success', 'calendar.occurrence.cancelled');

        return $this->redirectToRoute('calendar_item_show', ['id' => $item->getId(), 'date' => $date]);
    }

    /** Removes the change: the occurrence takes place as in the series again */
    #[Route('/item/{id<\d+>}/occurrence/{date<\d{4}-\d{2}-\d{2}>}/restore', name: 'calendar_occurrence_restore', methods: ['POST'])]
    #[IsGranted(CalendarItemVoter::EDIT, 'item')]
    #[IsCsrfTokenValid('calendar-occurrence')]
    public function restoreOccurrence(CalendarItem $item, string $date): Response
    {
        $exception = $this->occurrence($item, $date)->exception;
        if (null !== $exception) {
            $item->removeException($exception);
            $this->em->flush();
        }
        $this->addFlash('success', 'calendar.occurrence.restored');

        return $this->redirectToRoute('calendar_item_show', ['id' => $item->getId(), 'date' => $date]);
    }

    /** Sends the item as .ics to the external guests, from the organization's mailbox */
    #[Route('/item/{id<\d+>}/invite', name: 'calendar_item_invite', methods: ['POST'])]
    #[IsGranted(CalendarItemVoter::EDIT, 'item')]
    #[IsCsrfTokenValid('calendar-invite')]
    public function invite(CalendarItem $item, #[CurrentUser] User $user, CalendarInvitation $invitation, TranslatorInterface $translator): Response
    {
        $delivery = $invitation->invite($item, $user);
        $this->em->flush();
        $problem = $delivery->problem();
        if ($delivery->mailed > 0) {
            $this->addFlash('success', $translator->trans('calendar.invite.sent', ['%count%' => $delivery->mailed, '%account%' => $delivery->account?->getEmailAddress() ?? '']));
        } elseif (null !== $problem) {
            $this->addFlash('error', $translator->trans(...$problem));
        } else {
            $this->addFlash('error', 'calendar.invite.none');
        }

        return $this->redirectToRoute('calendar_item_show', ['id' => $item->getId()]);
    }

    /** The item as .ics file, e.g. to send it to guests yourself */
    #[Route('/item/{id<\d+>}/termin.ics', name: 'calendar_item_ics')]
    #[IsGranted(CalendarItemVoter::EDIT, 'item')]
    public function ics(CalendarItem $item, CalendarInvitation $invitation): Response
    {
        if ($item->isTask() || null === $item->getStartsAt()) {
            throw $this->createNotFoundException();
        }

        return new Response($invitation->itemIcs($item), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="termin-'.$item->getId().'.ics"',
        ]);
    }

    private function occurrence(CalendarItem $item, string $date): Occurrence
    {
        $day = self::parseDate($date);

        return (null === $day ? null : $this->calendar->occurrenceOn($item, $day)) ?? throw $this->createNotFoundException();
    }

    #[Route('/item/{id<\d+>}/edit', name: 'calendar_item_edit')]
    #[IsGranted(CalendarItemVoter::EDIT, 'item')]
    public function edit(Request $request, CalendarItem $item, #[CurrentUser] User $user, OrganizationRepository $organizations): Response
    {
        return $this->handleForm($request, $user, $item, $organizations);
    }

    #[Route('/item/{id<\d+>}/done', name: 'calendar_item_done', methods: ['POST'])]
    #[IsGranted(CalendarItemVoter::EDIT, 'item')]
    #[IsCsrfTokenValid('calendar-item')]
    public function done(Request $request, CalendarItem $item, #[CurrentUser] User $user): Response
    {
        $item->setDone(!$item->isDone(), $user);
        $this->em->flush();

        return $this->redirect($this->safeReturnUrl($request) ?? $this->generateUrl('calendar_item_show', ['id' => $item->getId()]));
    }

    #[Route('/item/{id<\d+>}/comment', name: 'calendar_item_comment', methods: ['POST'])]
    #[IsGranted(CalendarItemVoter::EDIT, 'item')]
    #[IsCsrfTokenValid('calendar-item-comment')]
    public function comment(Request $request, CalendarItem $item, #[CurrentUser] User $user): Response
    {
        $comment = Comment::onCalendarItem($item, $user)->setBody($request->getPayload()->getString('body'));
        if ('' !== $comment->getBody()) {
            $this->em->persist($comment);
            $this->em->flush();
            $this->notifier->commentAdded($comment, $user);
            $this->em->flush();
        }

        return $this->redirectToRoute('calendar_item_show', ['id' => $item->getId(), '_fragment' => 'comments']);
    }

    #[Route('/item/{id<\d+>}/comment/{comment<\d+>}/delete', name: 'calendar_item_comment_delete', methods: ['POST'])]
    #[IsGranted(CalendarItemVoter::EDIT, 'item')]
    #[IsCsrfTokenValid('calendar-item-comment')]
    public function deleteComment(CalendarItem $item, Comment $comment, #[CurrentUser] User $user): Response
    {
        if ($comment->getCalendarItem() !== $item || $comment->getAuthor() !== $user) {
            throw $this->createAccessDeniedException();
        }
        $this->em->remove($comment);
        $this->em->flush();

        return $this->redirectToRoute('calendar_item_show', ['id' => $item->getId(), '_fragment' => 'comments']);
    }

    #[Route('/item/{id<\d+>}/delete', name: 'calendar_item_delete', methods: ['POST'])]
    #[IsGranted(CalendarItemVoter::EDIT, 'item')]
    #[IsCsrfTokenValid(new Expression('"delete-calendar-item-" ~ args["item"].getId()'))]
    public function delete(CalendarItem $item): Response
    {
        $month = $item->getDate()->format('Y-m');
        $this->em->remove($item);
        $this->em->flush();
        $this->addFlash('success', 'flash.deleted');

        return $this->redirectToRoute('calendar_month', ['month' => $month]);
    }

    private function handleForm(Request $request, User $user, CalendarItem $item, OrganizationRepository $organizations, ?string $source = null): Response
    {
        $isNew = null === $item->getId();
        // assignees when the form was opened: automatic saving in between already stores new ones, notified are they on "Save"
        $openedWith = array_map(intval(...), explode(',', $request->getPayload()->getString('assignees_before')));
        $previousAssignees = $request->getPayload()->has('assignees_before')
            ? array_values(array_filter($item->getAssignees()->toArray(), static fn (User $u): bool => \in_array($u->getId(), $openedWith, true)))
            : $item->getAssignees()->toArray();
        $form = $this->createForm(CalendarItemFormType::class, $item, [
            'users' => $this->memberships->colleaguesOf($user),
            'organizations' => $organizations->findForUser($user, $item->isTask() ? Feature::Tasks : Feature::Calendar),
            'projects' => $this->projects->findVisibleFor($user, $item->getProject()),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Projekt bestimmt die Organisation, damit alle Projektbeteiligten den Eintrag sehen
            if (null !== $item->getProject()) {
                $item->setOrganization($item->getProject()->getOrganization());
            }
            $item->completeDoneBy($user);
            $this->em->persist($item);
            $this->em->flush();
            if (!AutosaveListener::isAutosave($request)) {
                $this->notifier->calendarAssigned($item, array_filter($item->getAssignees()->toArray(), static fn (User $u): bool => !\in_array($u, $previousAssignees, true)), $user);
                $this->em->flush();
            }
            $this->addFlash('success', $isNew ? 'calendar.created' : 'flash.saved');
            // a task started from the task list goes back there instead of switching to the calendar
            $back = $request->query->getString('back');
            if ($isNew && $item->isTask() && 1 === preg_match('#^/tasks(\?[^\s]*)?$#', $back)) {
                return $this->redirect($back);
            }

            return $this->redirectToRoute('calendar_item_show', ['id' => $item->getId()]);
        }
        if ($form->isSubmitted() && !$isNew) {
            $this->em->refresh($item);
        }

        return $this->render('calendar/form.html.twig', ['form' => $form, 'item' => $isNew ? null : $item, 'source' => $source]
            + $this->sidebarContext($request, $user, $item->getDate()));
    }

    /**
     * @param non-empty-list<\DateTimeImmutable> $days
     */
    private function renderTimeline(Request $request, User $user, array $days, string $mode, bool $isStart = false): Response
    {
        $project = $this->projectFilter($request);
        $last = $days[\count($days) - 1];
        $occurrences = $this->calendar->occurrences($user, $days[0], $last->modify('+1 day'), $project);
        $columns = [];
        foreach ($days as $day) {
            $allDay = [];
            $timed = [];
            foreach (CalendarService::forDay($occurrences, $day) as $occurrence) {
                if ($occurrence->isAllDayLike()) {
                    $allDay[] = $occurrence;
                } else {
                    $timed[] = ['o' => $occurrence, 'start' => $occurrence->startMinute($day), 'end' => $occurrence->endMinute($day)];
                }
            }
            $columns[] = ['date' => $day, 'all_day' => $allDay, 'timed' => self::layoutLanes($timed)];
        }

        return $this->render('calendar/timeline.html.twig', [
            'mode' => $mode,
            'is_start' => $isStart,
            'columns' => $columns,
            'first' => $days[0],
        ] + $this->sidebarContext($request, $user, $days[0]));
    }

    /**
     * Overlapping entries side by side: each gets a lane and the number of lanes of its overlap group.
     *
     * @param list<array{o: Occurrence, start: int, end: int}> $timed
     *
     * @return list<array{o: Occurrence, start: int, end: int, lane: int, lanes: int}>
     */
    private static function layoutLanes(array $timed): array
    {
        usort($timed, static fn (array $a, array $b): int => [$a['start'], $b['end']] <=> [$b['start'], $a['end']]);
        // Group index per entry; a new group starts when an entry begins after all previous ones ended
        $placed = [];
        $laneCount = [];
        $laneEnds = [];
        $groupEnd = -1;
        $groupIndex = -1;
        foreach ($timed as $entry) {
            if ($entry['start'] >= $groupEnd) {
                ++$groupIndex;
                $laneEnds = [];
                $groupEnd = -1;
            }
            $lane = 0;
            while (isset($laneEnds[$lane]) && $laneEnds[$lane] > $entry['start']) {
                ++$lane;
            }
            $laneEnds[$lane] = $entry['end'];
            $groupEnd = max($groupEnd, $entry['end']);
            $laneCount[$groupIndex] = \count($laneEnds);
            $placed[] = [$groupIndex, $entry + ['lane' => $lane]];
        }

        return array_map(static fn (array $p): array => $p[1] + ['lanes' => $laneCount[$p[0]]], $placed);
    }

    /**
     * Middle column of all calendar pages: mini month (from ?month= or the shown date) and upcoming entries.
     *
     * @return array<string, mixed>
     */
    private function sidebarContext(Request $request, User $user, \DateTimeImmutable $reference): array
    {
        $project = $this->projectFilter($request);
        $month = self::parseDate($request->query->getString('month').'-01') ?? $reference;
        $month = $month->modify('first day of this month')->setTime(0, 0);
        $gridStart = $month->modify('monday this week');
        $gridEnd = $month->modify('last day of this month')->modify('sunday this week')->modify('+1 day');

        $occurrences = $this->calendar->occurrences($user, $gridStart, $gridEnd, $project);
        $weeks = [];
        for ($day = $gridStart; $day < $gridEnd; $day = $day->modify('+1 day')) {
            $key = $day->format('o-W');
            $weeks[$key] ??= ['year' => (int) $day->format('o'), 'number' => (int) $day->format('W'), 'days' => []];
            $dayOccurrences = CalendarService::forDay($occurrences, $day);
            $weeks[$key]['days'][] = [
                'date' => $day,
                'in_month' => $day->format('m') === $month->format('m'),
                'count' => \count($dayOccurrences),
                'colors' => \array_slice(array_values(array_unique(array_map(static fn (Occurrence $o): string => $o->item->getColor(), $dayOccurrences))), 0, 3),
            ];
        }

        $now = new \DateTimeImmutable();
        $upcoming = array_values(array_filter(
            $this->calendar->occurrences($user, $now->setTime(0, 0), $now->modify('+30 days'), $project),
            static fn (Occurrence $o): bool => !$o->item->isDone() && $o->end >= $now,
        ));

        return [
            'mini_month' => $month,
            'mini_weeks' => array_values($weeks),
            'upcoming' => \array_slice($upcoming, 0, 8),
            'project_filter' => $project,
            'projects' => $this->projects->findVisibleFor($user),
        ];
    }

    /**
     * @return non-empty-list<\DateTimeImmutable>
     */
    private static function weekDays(\DateTimeImmutable $monday): array
    {
        $days = [$monday];
        for ($i = 1; $i < 7; ++$i) {
            $days[] = $monday->modify("+$i days");
        }

        return $days;
    }

    private function projectFilter(Request $request): ?int
    {
        return $request->query->getInt('project') ?: null;
    }

    private function safeReturnUrl(Request $request): ?string
    {
        $url = $request->getPayload()->getString('return');

        return str_starts_with($url, '/') && !str_starts_with($url, '//') ? $url : null;
    }

    private static function parseDate(string $value): ?\DateTimeImmutable
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return false === $date ? null : $date;
    }
}
