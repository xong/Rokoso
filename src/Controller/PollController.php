<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\AgendaItem;
use App\Entity\CommunityTopic;
use App\Entity\ForumTopic;
use App\Entity\Meeting;
use App\Entity\Poll;
use App\Entity\PollAnswer;
use App\Entity\User;
use App\Entity\WikiPage;
use App\Enum\Feature;
use App\Enum\PollKind;
use App\Form\PollEditType;
use App\Form\PollFormType;
use App\Poll\PollService;
use App\Repository\OrganizationRepository;
use App\Repository\PollRepository;
use App\Repository\ProjectRepository;
use App\Security\Voter\CommunityTopicVoter;
use App\Security\Voter\ForumVoter;
use App\Security\Voter\MeetingVoter;
use App\Security\Voter\PollVoter;
use App\Security\Voter\ProjectVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Votes, circular resolutions and date finding.
 */
#[Route('/polls')]
final class PollController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly PollRepository $polls,
        private readonly PollService $service,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('', name: 'poll_index')]
    public function index(Request $request, #[CurrentUser] User $user): Response
    {
        return $this->render('poll/index.html.twig', $this->listContext($request, $user));
    }

    /**
     * New poll, optionally attached to a forum topic (?topic=), agenda item (?agenda=), meeting (?meeting=) or project (?project=).
     */
    #[Route('/new', name: 'poll_new')]
    public function new(Request $request, #[CurrentUser] User $user, OrganizationRepository $organizations, ProjectRepository $projects): Response
    {
        $choices = $organizations->findForUser($user, Feature::Polls);
        if ([] === $choices) {
            $this->addFlash('error', 'poll.no_organization');

            return $this->redirectToRoute('poll_index');
        }
        $poll = new Poll($choices[0], $user);
        $poll->setKind(PollKind::tryFrom($request->query->getString('kind')) ?? PollKind::Decision);
        // elections are usually secret (many statutes require it on request)
        $poll->setSecret(PollKind::Election === $poll->getKind());
        $lock = false;
        // ?template=: start from a poll saved as template (same organization, if the user may create polls there)
        $templateLabels = null;
        $template = $this->polls->find($request->query->getInt('template'));
        if (null !== $template && $template->isTemplate() && $this->isGranted(PollVoter::VIEW, $template)) {
            $templateLabels = $poll->copyFrom($template);
            if (\in_array($template->getOrganization(), $choices, true)) {
                $poll->setOrganization($template->getOrganization());
            }
        }

        $topic = $this->em->find(ForumTopic::class, $request->query->getInt('topic'));
        $agendaItem = $this->em->find(AgendaItem::class, $request->query->getInt('agenda'));
        $meeting = $this->em->find(Meeting::class, $request->query->getInt('meeting'));
        $project = $projects->find($request->query->getInt('project'));
        $communityTopic = $this->em->find(CommunityTopic::class, $request->query->getInt('community_topic'));
        if (null !== $communityTopic && $this->isGranted(CommunityTopicVoter::INTERNAL, $communityTopic)) {
            $poll->setCommunityTopic($communityTopic)->setOrganization($communityTopic->getOrganization())
                ->setProject($communityTopic->getProject())->setTitle($communityTopic->getTitle());
            $lock = true;
        } elseif (null !== $topic && $this->isGranted(ForumVoter::VIEW, $topic)) {
            $poll->setTopic($topic)->setOrganization($topic->getOrganization())->setProject($topic->getProject())->setTitle($topic->getTitle());
            $lock = true;
        } elseif (null !== $agendaItem && $this->isGranted(MeetingVoter::VIEW, $agendaItem->getMeeting())) {
            $poll->setAgendaItem($agendaItem)->setOrganization($agendaItem->getMeeting()->getOrganization())
                ->setProject($agendaItem->getMeeting()->getProject())->setTitle($agendaItem->getTitle());
            $lock = true;
        } elseif (null !== $meeting && $this->isGranted(MeetingVoter::VIEW, $meeting)) {
            $poll->setMeeting($meeting)->setOrganization($meeting->getOrganization())->setProject($meeting->getProject())
                ->setTitle($this->translator->trans('poll.schedule_title', ['%title%' => $meeting->getTitle()]));
            $lock = true;
        } elseif (null !== $project && $this->isGranted(ProjectVoter::VIEW, $project)) {
            $poll->setProject($project);
            if (null !== $project->getOrganization() && \in_array($project->getOrganization(), $choices, true)) {
                $poll->setOrganization($project->getOrganization());
            }
        }

        $form = $this->createForm(PollFormType::class, $poll, [
            'organizations' => $lock ? [$poll->getOrganization()] : $choices,
            'projects' => $projects->findVisibleFor($user),
            'lock_organization' => $lock,
        ]);
        if (null !== $templateLabels) {
            $form->get('options')->setData(implode("\n", $templateLabels));
        }
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            [$labels, $slots] = $this->readOptions($form, $poll);
            if (\in_array($poll->getKind(), [PollKind::Choice, PollKind::Ranking, PollKind::Points], true) && \count($labels) < 2) {
                $form->get('options')->addError(new FormError($this->translator->trans('poll.options_min')));
            } elseif (PollKind::Signup === $poll->getKind() && [] === $labels) {
                $form->get('options')->addError(new FormError($this->translator->trans('poll.signup.options_min')));
            } elseif (PollKind::Election === $poll->getKind() && [] === $labels) {
                $form->get('options')->addError(new FormError($this->translator->trans('poll.election.candidates_min')));
            } elseif (PollKind::Schedule === $poll->getKind() && [] === $slots) {
                $form->get('slot1')->addError(new FormError($this->translator->trans('poll.slots_min')));
            } else {
                if (null !== $poll->getProject() && null !== $poll->getProject()->getOrganization() && $poll->getProject()->getOrganization() !== $poll->getOrganization()) {
                    $poll->setProject(null);
                }
                $this->service->create($poll, $labels, $slots, $user);
                $this->em->flush();
                $this->addFlash('success', 'poll.created_flash');

                return $this->redirectToRoute('poll_show', ['id' => $poll->getId()]);
            }
        }

        return $this->render('poll/form.html.twig', [
            'form' => $form,
            'poll' => $poll,
            'templates' => $lock ? [] : $this->polls->findTemplates($user),
            'template' => null !== $templateLabels ? $template : null,
        ] + $this->listContext($request, $user));
    }

    /** Saves a poll as template for new polls of its organization, or removes it from the templates */
    #[Route('/{id<\d+>}/template', name: 'poll_template', methods: ['POST'])]
    #[IsGranted(PollVoter::MANAGE, 'poll')]
    #[IsCsrfTokenValid('poll-template')]
    public function template(Poll $poll): Response
    {
        $poll->setTemplate(!$poll->isTemplate());
        $this->em->flush();
        $this->addFlash('success', $poll->isTemplate() ? 'poll.template.saved' : 'poll.template.removed');

        return $this->redirectToRoute('poll_show', ['id' => $poll->getId()]);
    }

    #[Route('/{id<\d+>}', name: 'poll_show')]
    #[IsGranted(PollVoter::VIEW, 'poll')]
    public function show(Request $request, Poll $poll, #[CurrentUser] User $user): Response
    {
        $canManage = $this->isGranted(PollVoter::MANAGE, $poll);

        return $this->render('poll/show.html.twig', [
            'poll' => $poll,
            'can_vote' => $this->isGranted(PollVoter::VOTE, $poll),
            'can_manage' => $canManage,
            // sign-ups: everybody sees who is in before signing up
            'show_results' => $poll->isEnded() || PollKind::Signup === $poll->getKind() || (!$poll->isSecret() && ($canManage || $poll->hasVoted($user))),
            'statement' => $this->em->getRepository(WikiPage::class)->findOneBy(['statementPoll' => $poll]),
        ] + $this->listContext($request, $user, $poll));
    }

    /**
     * Payload: choice[] = option ids (decision/choice) or slot[optionId] = 1 (yes) | 2 (maybe) | 0 (no).
     */
    #[Route('/{id<\d+>}/vote', name: 'poll_vote', methods: ['POST'])]
    #[IsGranted(PollVoter::VOTE, 'poll')]
    #[IsCsrfTokenValid('poll-vote')]
    public function vote(Request $request, Poll $poll, #[CurrentUser] User $user): Response
    {
        $payload = $request->getPayload();
        $answers = [];
        if (PollKind::Schedule === $poll->getKind()) {
            foreach ($payload->all('slot') as $id => $value) {
                $answers[(int) $id] = is_numeric($value) ? (int) $value : 0;
            }
        } elseif (PollKind::Points === $poll->getKind()) {
            foreach ($payload->all('points') as $id => $points) {
                if (is_numeric($points)) {
                    $answers[(int) $id] = (int) $points;
                }
            }
        } elseif (PollKind::Ranking === $poll->getKind()) {
            foreach ($payload->all('rank') as $id => $place) {
                if (is_numeric($place)) {
                    $answers[(int) $id] = (int) $place;
                }
            }
        } else {
            foreach ($payload->all('choice') as $id) {
                if (is_numeric($id)) {
                    $answers[(int) $id] = PollAnswer::YES;
                }
            }
        }
        if ($this->service->vote($poll, $user, $answers, $payload->getString('reason'))) {
            $this->em->flush();
            $this->addFlash('success', 'poll.voted_flash');
        } else {
            $this->addFlash('error', match (true) {
                $this->service->lacksReason($poll, $answers, $payload->getString('reason')) => 'poll.reason.missing',
                PollKind::Ranking === $poll->getKind() => 'poll.ranking.invalid',
                PollKind::Points === $poll->getKind() => $this->translator->trans('poll.points.invalid', ['%count%' => $poll->getPoints()]),
                PollKind::Signup === $poll->getKind() => 'poll.signup.full',
                PollKind::Election === $poll->getKind() => $this->translator->trans('poll.election.invalid', ['%count%' => $poll->getSeats()]),
                $poll->isMultiple() => 'poll.vote_invalid',
                default => 'poll.vote_invalid_single',
            });
        }

        return $this->redirectToRoute('poll_show', ['id' => $poll->getId()]);
    }

    /**
     * Corrections while the poll runs: title, explanation and deadline (extend or shorten). Kind, options and
     * settings stay as they were voted on.
     */
    #[Route('/{id<\d+>}/edit', name: 'poll_edit', methods: ['GET', 'POST'])]
    #[IsGranted(PollVoter::MANAGE, 'poll')]
    public function edit(Request $request, Poll $poll, #[CurrentUser] User $user): Response
    {
        if ($poll->isEnded()) {
            return $this->redirectToRoute('poll_show', ['id' => $poll->getId()]);
        }
        $form = $this->createForm(PollEditType::class, $poll);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->em->flush();
            $this->addFlash('success', 'poll.edit.saved');

            return $this->redirectToRoute('poll_show', ['id' => $poll->getId()]);
        }

        return $this->render('poll/edit.html.twig', ['form' => $form, 'poll' => $poll] + $this->listContext($request, $user, $poll));
    }

    /**
     * Ends the poll; for date finding with the chosen slot (option).
     */
    #[Route('/{id<\d+>}/close', name: 'poll_close', methods: ['POST'])]
    #[IsGranted(PollVoter::MANAGE, 'poll')]
    #[IsCsrfTokenValid('poll-close')]
    public function close(Request $request, Poll $poll, #[CurrentUser] User $user): Response
    {
        $option = $request->getPayload()->getString('option');
        $chosen = ctype_digit($option) ? $poll->getOption((int) $option) : null;
        $this->service->close($poll, $user, $chosen);
        $this->em->flush();
        $this->addFlash('success', null !== $poll->getResolution()
            ? $this->translator->trans('poll.closed_resolution_flash', ['%number%' => $poll->getResolution()->getNumber()])
            : (null !== $poll->getCalendarItem() ? 'poll.closed_date_flash' : 'poll.closed_flash'));

        return $this->redirectToRoute('poll_show', ['id' => $poll->getId()]);
    }

    /** Notifies everybody who has not voted yet; at most every six hours. */
    #[Route('/{id<\d+>}/remind', name: 'poll_remind', methods: ['POST'])]
    #[IsGranted(PollVoter::MANAGE, 'poll')]
    #[IsCsrfTokenValid('poll-remind')]
    public function remind(Poll $poll, #[CurrentUser] User $user): Response
    {
        if ($poll->canRemind()) {
            $count = $this->service->remind($poll, $user);
            $poll->setRemindedAt(new \DateTimeImmutable());
            $this->em->flush();
            $this->addFlash('success', $this->translator->trans('poll.remind.done', ['%count%' => $count]));
        }

        return $this->redirectToRoute('poll_show', ['id' => $poll->getId()]);
    }

    #[Route('/{id<\d+>}/reopen', name: 'poll_reopen', methods: ['POST'])]
    #[IsGranted(PollVoter::MANAGE, 'poll')]
    #[IsCsrfTokenValid('poll-reopen')]
    public function reopen(Poll $poll): Response
    {
        // a lot or a run-off builds on the result: no reopening afterwards
        if (null === $poll->getResolution() && null === $poll->getCalendarItem() && null === $poll->getLotDrawnAt() && null === $poll->getRunoff()) {
            $poll->reopen();
            if (null !== $poll->getDeadline() && $poll->getDeadline() <= new \DateTimeImmutable()) {
                $poll->setDeadline(null);
            }
            $this->em->flush();
            $this->addFlash('success', 'poll.reopened_flash');
        }

        return $this->redirectToRoute('poll_show', ['id' => $poll->getId()]);
    }

    /** Elections: a run-off among the candidates tied for the last seat. */
    #[Route('/{id<\d+>}/runoff', name: 'poll_runoff', methods: ['POST'])]
    #[IsGranted(PollVoter::MANAGE, 'poll')]
    #[IsCsrfTokenValid('poll-tie')]
    public function runoff(Poll $poll, #[CurrentUser] User $user): Response
    {
        if (!$poll->isEnded() || !$poll->hasTieForLastSeat() || null !== $poll->getRunoff()) {
            return $this->redirectToRoute('poll_show', ['id' => $poll->getId()]);
        }
        $runoff = $this->service->runoff($poll, $user);
        $this->em->flush();
        $this->addFlash('success', 'poll.election.runoff_flash');

        return $this->redirectToRoute('poll_show', ['id' => $runoff->getId()]);
    }

    /** Elections: the lot decides the seats left open by a tie (when the rules allow it). */
    #[Route('/{id<\d+>}/lot', name: 'poll_lot', methods: ['POST'])]
    #[IsGranted(PollVoter::MANAGE, 'poll')]
    #[IsCsrfTokenValid('poll-tie')]
    public function lot(Poll $poll, #[CurrentUser] User $user): Response
    {
        if ($poll->isEnded() && $poll->hasTieForLastSeat() && null === $poll->getRunoff()) {
            $this->service->drawLot($poll, $user);
            $this->em->flush();
            $this->addFlash('success', 'poll.election.lot_flash');
        }

        return $this->redirectToRoute('poll_show', ['id' => $poll->getId()]);
    }

    /**
     * Protocol of an ended poll for the files: eligible, present (in a meeting), votes cast, abstentions, result per
     * option, tie-break (run-off or lot) – the details the statutes ask for (Satzung Halle § 6).
     */
    #[Route('/{id<\d+>}/protocol', name: 'poll_protocol', methods: ['GET'])]
    #[IsGranted(PollVoter::VIEW, 'poll')]
    public function protocol(Poll $poll): Response
    {
        if (!$poll->isEnded() || PollKind::Schedule === $poll->getKind()) {
            return $this->redirectToRoute('poll_show', ['id' => $poll->getId()]);
        }

        return $this->render('poll/protocol.html.twig', ['poll' => $poll]);
    }

    /**
     * Elections: enter the result as function ("position") in the memberships of the elected – each elected candidate
     * is matched to a member (preselected by name).
     */
    #[Route('/{id<\d+>}/positions', name: 'poll_positions', methods: ['POST'])]
    #[IsGranted(PollVoter::MANAGE, 'poll')]
    #[IsCsrfTokenValid('poll-positions')]
    public function positions(Request $request, Poll $poll, #[CurrentUser] User $user): Response
    {
        $organization = $poll->getOrganization();
        if (!$poll->isEnded() || !$organization->isAdmin($user)) {
            throw $this->createAccessDeniedException();
        }
        $members = $request->getPayload()->all('member');
        $positions = $request->getPayload()->all('position');
        $count = 0;
        foreach ($poll->getElected() as $option) {
            $memberId = (int) ($members[(string) $option->getId()] ?? 0);
            $position = mb_substr(trim((string) ($positions[(string) $option->getId()] ?? '')), 0, 80);
            foreach ($organization->getMemberships() as $membership) {
                if ($membership->getUser()->getId() === $memberId && '' !== $position) {
                    $membership->setPosition($position);
                    ++$count;
                }
            }
        }
        $this->em->flush();
        $this->addFlash('success', $this->translator->trans('poll.election.positions_flash', ['%count%' => $count]));

        return $this->redirectToRoute('poll_show', ['id' => $poll->getId()]);
    }

    #[Route('/{id<\d+>}/delete', name: 'poll_delete', methods: ['POST'])]
    #[IsGranted(PollVoter::MANAGE, 'poll')]
    #[IsCsrfTokenValid('poll-delete')]
    public function delete(Poll $poll): Response
    {
        $this->em->remove($poll);
        $this->em->flush();
        $this->addFlash('success', 'flash.deleted');

        return $this->redirectToRoute('poll_index');
    }

    /**
     * @param FormInterface<Poll> $form
     *
     * @return array{0: list<string>, 1: list<array{0: \DateTimeImmutable, 1: \DateTimeImmutable|null}>}
     */
    private function readOptions(FormInterface $form, Poll $poll): array
    {
        $labels = [];
        $slots = [];
        if (\in_array($poll->getKind(), [PollKind::Choice, PollKind::Election, PollKind::Ranking, PollKind::Signup, PollKind::Points], true)) {
            $text = $form->get('options')->getData();
            $lines = preg_split('/\R/', \is_string($text) ? $text : '') ?: [];
            $labels = array_values(array_unique(array_filter(array_map('trim', $lines), static fn (string $l): bool => '' !== $l)));
        }
        if (PollKind::Schedule === $poll->getKind()) {
            $minutes = $form->get('slotMinutes')->getData();
            for ($i = 1; $i <= PollFormType::SLOTS; ++$i) {
                $start = $form->get('slot'.$i)->getData();
                if ($start instanceof \DateTimeImmutable) {
                    $slots[] = [$start, \is_int($minutes) && $minutes > 0 ? $start->modify('+'.$minutes.' minutes') : null];
                }
            }
            usort($slots, static fn (array $a, array $b): int => $a[0] <=> $b[0]);
        }

        return [$labels, $slots];
    }

    /**
     * @return array<string, mixed>
     */
    private function listContext(Request $request, User $user, ?Poll $current = null): array
    {
        $ended = $request->query->getBoolean('ended', null !== $current && $current->isEnded());

        return [
            'polls' => $this->polls->findForUser($user, $ended, 100),
            'ended' => $ended,
            'current' => $current,
        ];
    }
}
