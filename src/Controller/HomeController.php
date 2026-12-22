<?php

declare(strict_types=1);

namespace App\Controller;

use App\Acknowledgement\Acknowledgements;
use App\Calendar\CalendarService;
use App\Calendar\Occurrence;
use App\Community\CommunityForums;
use App\Community\ForumSummary;
use App\Community\StartPage;
use App\Entity\CalendarItem;
use App\Entity\Notification;
use App\Entity\Organization;
use App\Entity\User;
use App\Enum\CalendarItemType;
use App\Enum\NotificationType;
use App\Mail\MessageFilter;
use App\Mail\WaitingRequests;
use App\Repository\CalendarItemRepository;
use App\Repository\ForumTopicRepository;
use App\Repository\MailAccountRepository;
use App\Repository\MeetingRepository;
use App\Repository\MessageRepository;
use App\Repository\NotificationRepository;
use App\Repository\OrganizationRepository;
use App\Repository\PollRepository;
use App\Service\Changelog;
use App\Service\SetupChecklist;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Start page "Heute": what needs the user's attention across all areas.
 */
final class HomeController extends AbstractController
{
    private const int LIMIT = 6;

    /** Cookie: organization chosen on "Heute" (per device; empty = all) */
    public const string ORG_COOKIE = 'today_org';

    /** After signing in and as start of the installed app: the page chosen in the profile, otherwise "Heute" */
    #[Route('/start', name: 'start', methods: ['GET'])]
    public function start(#[CurrentUser] User $user, StartPage $startPage): Response
    {
        [$route, $parameters] = $startPage->route($user) ?? ['home', []];

        return $this->redirectToRoute($route, $parameters);
    }

    #[Route('/', name: 'home')]
    public function home(
        Request $request,
        #[CurrentUser] User $user,
        CommunityForums $forums,
        OrganizationRepository $organizations,
        MessageRepository $messages,
        CalendarItemRepository $items,
        CalendarService $calendar,
        MeetingRepository $meetings,
        PollRepository $polls,
        ForumTopicRepository $topics,
        NotificationRepository $notifications,
        SetupChecklist $setup,
        MailAccountRepository $mailAccounts,
        Changelog $changelog,
        Acknowledgements $acknowledgements,
        WaitingRequests $waiting,
    ): Response {
        // parents without an organization: straight into their forum, with several the overview
        if ($forums->isForumOnly($user)) {
            $list = $forums->forUser($user);

            return 1 === \count($list)
                ? $this->redirectToRoute('community_index', ['slug' => $list[0]->getSlug()])
                : $this->redirectToRoute('home_forums');
        }

        $now = new \DateTimeImmutable();
        $own = $organizations->findForUser($user);
        $organization = $this->chosenOrganization($request, $own);
        // with an organization chosen only its entries (personal entries without organization are left out)
        $keep = static fn (array $list): array => null === $organization ? array_values($list) : array_values(array_filter(
            $list,
            static fn (object $entry): bool => $organization === (method_exists($entry, 'getOrganization') ? $entry->getOrganization() : null),
        ));

        $events = array_filter(
            $calendar->occurrences($user, $now->setTime(0, 0), $now->setTime(0, 0)->modify('+8 days')),
            static fn (Occurrence $o): bool => CalendarItemType::Task !== $o->item->getType() && !$o->isCancelled() && $o->end > $now
                && (null === $organization || $o->item->getOrganization() === $organization),
        );
        $recentTopics = $topics->recentFor($user, 20);
        $unreadTopics = $topics->unreadIds($user, $recentTopics);
        $mentions = array_filter(
            $notifications->findForUser($user, true, 50),
            static fn (Notification $n): bool => NotificationType::Mentioned === $n->getType(),
        );
        $forumList = array_values(array_filter(
            $forums->forUser($user, true),
            static fn (ForumSummary $f): bool => null === $organization || $f->getOrganization() === $organization,
        ));

        $response = $this->render('home/today.html.twig', [
            'messages' => \array_slice($keep($messages->findForList($user, new MessageFilter('inbox', 'mine'))), 0, self::LIMIT),
            'tasks' => \array_slice($keep(array_filter(
                $items->findTasks($user, true, withDone: false),
                // due within a week or without a due date
                static fn (CalendarItem $t): bool => null === $t->getStartsAt() || $t->getStartsAt() < $now->modify('+8 days'),
            )), 0, self::LIMIT),
            'events' => \array_slice(array_values($events), 0, self::LIMIT),
            'meetings' => $meetings->findForUser($user, false, $organization?->getId(), null, 3, false),
            'polls' => \array_slice($keep($polls->findAwaitingVote($user)), 0, self::LIMIT),
            'topics' => \array_slice($keep(array_filter($recentTopics, static fn ($t): bool => \in_array($t->getId(), $unreadTopics, true))), 0, self::LIMIT),
            'mentions' => \array_slice(array_values($mentions), 0, self::LIMIT),
            'forums' => $forumList,
            'organizations' => \count($own) > 1 ? $own : [],
            'organization' => $organization,
            'setup' => $setup->stepsFor($user),
            'acknowledge' => $acknowledgements->pendingFor($user),
            'waiting' => $waiting->for($user, $now),
            'release' => $changelog->unseenBy($user),
            'sync_problems' => $mailAccounts->findWithSyncProblems($user),
            'now' => $now,
        ]);
        if ($request->query->has('org')) {
            $response->headers->setCookie(Cookie::create(self::ORG_COOKIE, null === $organization ? null : (string) $organization->getId(), new \DateTimeImmutable(null === $organization ? '-1 day' : '+1 year'), '/', null, $request->isSecure(), true, false, Cookie::SAMESITE_LAX));
        }

        return $response;
    }

    /** All forums of the account with what is new: for parents in several forums and from the menu */
    #[Route('/foren', name: 'home_forums', methods: ['GET'])]
    public function forums(#[CurrentUser] User $user, CommunityForums $forums): Response
    {
        return $this->render('home/forums.html.twig', [
            'forums' => $forums->forUser($user, true, 5),
            'forum_only' => $forums->isForumOnly($user),
        ]);
    }

    /**
     * Organization to show on "Heute" for people in several: ?org=<id> (remembered in a cookie), ?org=all for all.
     *
     * @param list<Organization> $own
     */
    private function chosenOrganization(Request $request, array $own): ?Organization
    {
        if (\count($own) < 2) {
            return null;
        }
        $id = $request->query->has('org') ? $request->query->getString('org') : $request->cookies->getString(self::ORG_COOKIE);
        foreach ($own as $organization) {
            if ((string) $organization->getId() === $id) {
                return $organization;
            }
        }

        return null;
    }

    #[Route('/setup/dismiss', name: 'home_setup_dismiss', methods: ['POST'])]
    public function dismissSetup(Request $request, #[CurrentUser] User $user, EntityManagerInterface $em): Response
    {
        if ($this->isCsrfTokenValid('setup-dismiss', $request->getPayload()->getString('_token'))) {
            $user->setSetupDismissed(true);
            $em->flush();
        }

        return $this->redirectToRoute('home');
    }
}
