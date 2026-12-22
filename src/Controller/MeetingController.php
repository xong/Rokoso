<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\AgendaItem;
use App\Entity\Attendance;
use App\Entity\Meeting;
use App\Entity\Poll;
use App\Entity\User;
use App\Enum\AttendanceStatus;
use App\Enum\Feature;
use App\Enum\MeetingAnswer;
use App\Form\AgendaItemFormType;
use App\Form\MeetingFormType;
use App\Mail\MailboxDelivery;
use App\Meeting\MeetingService;
use App\Repository\MeetingRepository;
use App\Repository\MembershipRepository;
use App\Repository\OrganizationRepository;
use App\Repository\PollRepository;
use App\Repository\ProjectRepository;
use App\Repository\StoredFileRepository;
use App\Security\Voter\FolderVoter;
use App\Security\Voter\MeetingVoter;
use App\Service\FileStorage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\String\Slugger\AsciiSlugger;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Committee meetings: agenda, invitation, attendance, minutes.
 */
#[Route('/meetings')]
final class MeetingController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly MeetingRepository $meetings,
        private readonly MeetingService $service,
        private readonly ProjectRepository $projects,
    ) {
    }

    #[Route('', name: 'meeting_index')]
    public function index(Request $request, #[CurrentUser] User $user): Response
    {
        return $this->render('meeting/index.html.twig', $this->listContext($request, $user));
    }

    #[Route('/new', name: 'meeting_new')]
    public function new(Request $request, #[CurrentUser] User $user, OrganizationRepository $organizations, MembershipRepository $memberships): Response
    {
        $choices = $organizations->findForUser($user, Feature::Meetings);
        if ([] === $choices) {
            $this->addFlash('error', 'meeting.no_organization');

            return $this->redirectToRoute('meeting_index');
        }
        $organization = $organizations->find($request->query->getInt('organization'));
        $meeting = new Meeting(\in_array($organization, $choices, true) ? $organization : $choices[0], $user);
        $project = $this->projects->find($request->query->getInt('project'));
        if (null !== $project && $this->isGranted('PROJECT_VIEW', $project)) {
            $meeting->setProject($project);
            if (null !== $project->getOrganization() && \in_array($project->getOrganization(), $choices, true)) {
                $meeting->setOrganization($project->getOrganization());
            }
        }

        // "Next meeting like this one": same frame and agenda, date to be chosen
        $template = $this->meetings->find($request->query->getInt('from'));
        if (null !== $template && $this->isGranted(MeetingVoter::VIEW, $template)) {
            $meeting->setOrganization($template->getOrganization())->setTitle($template->getTitle())->setProject($template->getProject())
                ->setLocation($template->getLocation())->setVideoUrl($template->getVideoUrl())->setDescription($template->getDescription())
                ->setGuestEmails($template->getGuestEmails())->setMinuteTaker($template->getMinuteTaker())
                ->setStartsAt($meeting->getStartsAt()->setTime((int) $template->getStartsAt()->format('H'), (int) $template->getStartsAt()->format('i')));
        } else {
            $template = null;
        }

        return $this->handleForm($request, $user, $meeting, ['organizations' => $choices, 'users' => $memberships->colleaguesOf($user)], $template);
    }

    #[Route('/{id<\d+>}', name: 'meeting_show')]
    #[IsGranted(MeetingVoter::VIEW, 'meeting')]
    public function show(Request $request, Meeting $meeting, #[CurrentUser] User $user, PollRepository $polls): Response
    {
        return $this->render('meeting/show.html.twig', [
            'meeting' => $meeting,
            'polls' => $polls->forMeeting($meeting),
            'can_manage' => $canManage = $this->isGranted(MeetingVoter::MANAGE, $meeting),
            'agenda_sources' => $canManage && !$meeting->isMinutesApproved() ? $this->meetings->findWithAgenda($meeting) : [],
            'postponed' => $canManage && $meeting->isPlannable() ? $this->meetings->findPostponedItems($meeting) : [],
        ] + $this->listContext($request, $user, $meeting));
    }

    #[Route('/{id<\d+>}/edit', name: 'meeting_edit')]
    #[IsGranted(MeetingVoter::MANAGE, 'meeting')]
    public function edit(Request $request, Meeting $meeting, #[CurrentUser] User $user): Response
    {
        if (null !== $locked = $this->lockedByMinutes($meeting)) {
            return $locked;
        }

        return $this->handleForm($request, $user, $meeting, [
            'organizations' => [$meeting->getOrganization()],
            'users' => $meeting->getOrganization()->getMembers(),
            'lock_organization' => true,
        ]);
    }

    #[Route('/{id<\d+>}/delete', name: 'meeting_delete', methods: ['POST'])]
    #[IsGranted(MeetingVoter::MANAGE, 'meeting')]
    #[IsCsrfTokenValid('meeting-delete')]
    public function delete(Meeting $meeting): Response
    {
        $this->em->remove($meeting);
        $this->em->flush();
        $this->addFlash('success', 'flash.deleted');

        return $this->redirectToRoute('meeting_index');
    }

    /**
     * Sends the invitation with agenda and .ics to all members and guests from the organization's mailbox
     * (never as system mail; without a mailbox members only get the notification).
     */
    #[Route('/{id<\d+>}/invite', name: 'meeting_invite', methods: ['POST'])]
    #[IsGranted(MeetingVoter::MANAGE, 'meeting')]
    #[IsCsrfTokenValid('meeting-invite')]
    public function invite(Meeting $meeting, #[CurrentUser] User $user, TranslatorInterface $translator): Response
    {
        if ($meeting->isCancelled()) {
            $this->addFlash('error', 'meeting.cancel.is_cancelled');
        } else {
            $delivery = $this->service->invite($meeting, $user);
            $this->em->flush();
            $this->flashDelivery($delivery, 'meeting.invited_flash', 'meeting.invited_no_mailbox', $translator);
        }

        return $this->redirectToRoute('meeting_show', ['id' => $meeting->getId()]);
    }

    /**
     * Cancels a meeting with an optional reason: it stays visible as cancelled, everyone invited is told.
     */
    #[Route('/{id<\d+>}/cancel', name: 'meeting_cancel')]
    #[IsGranted(MeetingVoter::MANAGE, 'meeting')]
    public function cancel(Request $request, Meeting $meeting, #[CurrentUser] User $user, TranslatorInterface $translator): Response
    {
        if (!$meeting->isCancellable()) {
            $this->addFlash('error', 'meeting.cancel.not_possible');

            return $this->redirectToRoute('meeting_show', ['id' => $meeting->getId()]);
        }
        if ($request->isMethod('POST')) {
            $this->assertToken($request, 'meeting-cancel');
            $delivery = $this->service->cancel($meeting, $user, $request->getPayload()->getString('reason'));
            $this->em->flush();
            if (null === $delivery) {
                $this->addFlash('success', 'meeting.cancel.done');
            } else {
                $this->flashDelivery($delivery, 'meeting.cancel.done_mailed', 'meeting.cancel.done_no_mailbox', $translator);
            }

            return $this->redirectToRoute('meeting_show', ['id' => $meeting->getId()]);
        }

        return $this->render('meeting/cancel.html.twig', ['meeting' => $meeting] + $this->listContext($request, $user, $meeting));
    }

    /** Takes back a cancellation; people are invited again with the usual button. */
    #[Route('/{id<\d+>}/reinstate', name: 'meeting_reinstate', methods: ['POST'])]
    #[IsGranted(MeetingVoter::MANAGE, 'meeting')]
    #[IsCsrfTokenValid('meeting-cancel')]
    public function reinstate(Meeting $meeting): Response
    {
        $meeting->reinstate();
        $this->service->syncCalendar($meeting);
        $this->em->flush();
        $this->addFlash('success', 'meeting.cancel.reinstated');

        return $this->redirectToRoute('meeting_show', ['id' => $meeting->getId()]);
    }

    /**
     * @param array{members: MailboxDelivery, guests: MailboxDelivery} $delivery
     */
    private function flashDelivery(array $delivery, string $success, string $noMailbox, TranslatorInterface $translator): void
    {
        ['members' => $members, 'guests' => $guests] = $delivery;
        $account = $members->account ?? $guests->account;
        if (null === $account) {
            // no mailbox: nobody got an email, members see it under their notifications
            $this->addFlash('error', $noMailbox);

            return;
        }
        $this->addFlash('success', $translator->trans($success, [
            '%count%' => $members->mailed + $guests->mailed,
            '%account%' => $account->getEmailAddress(),
        ]));
        foreach ([$members->problem(), $guests->problem()] as $problem) {
            if (null !== $problem) {
                $this->addFlash('error', $translator->trans(...$problem));
            }
        }
    }

    /** Approved minutes include the agenda and attendance: both stay as they are until the approval is withdrawn. */
    private function lockedByMinutes(Meeting $meeting): ?Response
    {
        if (!$meeting->isMinutesApproved()) {
            return null;
        }
        $this->addFlash('error', 'meeting.minutes_locked');

        return $this->redirectToRoute('meeting_show', ['id' => $meeting->getId()]);
    }

    #[Route('/{id<\d+>}/meeting.ics', name: 'meeting_ics')]
    #[IsGranted(MeetingVoter::VIEW, 'meeting')]
    public function ics(Meeting $meeting): Response
    {
        $url = $this->generateUrl('meeting_show', ['id' => $meeting->getId()], UrlGeneratorInterface::ABSOLUTE_URL);

        return new Response($this->service->ics($meeting, $url), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="sitzung-'.$meeting->getId().'.ics"',
        ]);
    }

    /**
     * Meeting pack ("Sitzungsmappe"): invitation with agenda as HTML plus all attachments the person may open, as ZIP.
     */
    #[Route('/{id<\d+>}/pack', name: 'meeting_pack')]
    #[IsGranted(MeetingVoter::VIEW, 'meeting')]
    public function pack(Meeting $meeting, FileStorage $storage): Response
    {
        $zipPath = (string) tempnam(sys_get_temp_dir(), 'pack');
        $zip = new \ZipArchive();
        $zip->open($zipPath, \ZipArchive::OVERWRITE);
        $slugger = new AsciiSlugger('de');
        $zip->addFromString('00-'.$slugger->slug($meeting->getTitle())->lower().'.html', $this->renderView('meeting/print.html.twig', ['meeting' => $meeting, 'pack' => true]));
        foreach ($meeting->getAgenda() as $index => $item) {
            foreach ($item->getAttachments() as $file) {
                $path = $storage->absolutePath($file->getStoragePath());
                if ($this->isGranted(FolderVoter::VIEW, $file) && is_file($path)) {
                    $zip->addFile($path, \sprintf('TOP%02d-%s/%s', $index + 1, $slugger->slug($item->getTitle())->lower(), $file->getFilename()));
                }
            }
        }
        $zip->close();

        $response = new BinaryFileResponse($zipPath);
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            $slugger->slug($meeting->getStartsAt()->format('Y-m-d').'-'.$meeting->getTitle())->lower().'.zip');
        $response->headers->set('Content-Type', 'application/zip');

        return $response->deleteFileAfterSend();
    }

    /**
     * Meeting mode for a projector or shared screen: one agenda item at a time, running polls of the meeting with their result.
     */
    #[Route('/{id<\d+>}/present', name: 'meeting_present')]
    #[IsGranted(MeetingVoter::VIEW, 'meeting')]
    public function present(Request $request, Meeting $meeting, PollRepository $polls): Response
    {
        $agenda = $meeting->getAgenda();
        $position = max(0, min(\count($agenda), $request->query->getInt('top')));

        return $this->render('meeting/present.html.twig', [
            'meeting' => $meeting,
            'agenda' => $agenda,
            'position' => $position,
            'item' => $agenda[$position - 1] ?? null,
            'polls' => array_values(array_filter($polls->forMeeting($meeting),
                static fn (Poll $p): bool => 0 === $position || $p->getAgendaItem() === $agenda[$position - 1])),
        ]);
    }

    /**
     * Own answer before the meeting: coming, sending the deputy, unsure, not coming (empty = withdraw).
     */
    #[Route('/{id<\d+>}/respond', name: 'meeting_respond', methods: ['POST'])]
    #[IsGranted(MeetingVoter::VIEW, 'meeting')]
    public function respond(Request $request, Meeting $meeting, #[CurrentUser] User $user): Response
    {
        $this->assertToken($request, 'meeting-respond');
        if (!$meeting->isOpenForResponses()) {
            $this->addFlash('error', 'meeting.rsvp.closed');

            return $this->redirectToRoute('meeting_show', ['id' => $meeting->getId()]);
        }
        $payload = $request->getPayload();
        $answer = MeetingAnswer::tryFrom($payload->getString('answer'));
        $meeting->respond($user, $answer, $payload->getString('deputy'));
        $this->em->flush();
        $this->addFlash('success', null === $answer ? 'meeting.rsvp.withdrawn' : 'meeting.rsvp.saved');

        return $this->redirectToRoute('meeting_show', ['id' => $meeting->getId(), '_fragment' => 'rsvp']);
    }

    /**
     * Attendance list: one status per member, prefilled from the answers given before.
     */
    #[Route('/{id<\d+>}/attendance', name: 'meeting_attendance')]
    #[IsGranted(MeetingVoter::MANAGE, 'meeting')]
    public function attendance(Request $request, Meeting $meeting, #[CurrentUser] User $user): Response
    {
        if (null !== $locked = $this->lockedByMinutes($meeting)) {
            return $locked;
        }
        if ($request->isMethod('POST')) {
            $this->assertToken($request, 'meeting-attendance');
            $input = $request->getPayload()->all('attendance');
            foreach ($meeting->getOrganization()->getMembers() as $member) {
                $status = AttendanceStatus::tryFrom((string) ($input[$member->getId() ?? 0] ?? ''));
                $attendance = $meeting->getAttendance($member);
                if (null === $status) {
                    if (null !== $attendance) {
                        $meeting->removeAttendance($attendance);
                    }
                } elseif (null === $attendance) {
                    $meeting->addAttendance(new Attendance($meeting, $member, $status));
                } else {
                    $attendance->setStatus($status);
                }
            }
            $meeting->markHeld();
            $this->em->flush();
            $this->addFlash('success', 'flash.saved');

            return $this->redirectToRoute('meeting_show', ['id' => $meeting->getId()]);
        }

        return $this->render('meeting/attendance.html.twig', [
            'meeting' => $meeting,
            'statuses' => AttendanceStatus::cases(),
        ] + $this->listContext($request, $user, $meeting));
    }

    /**
     * Minutes: text per agenda item plus general notes. Locked once approved.
     */
    #[Route('/{id<\d+>}/minutes', name: 'meeting_minutes')]
    #[IsGranted(MeetingVoter::MANAGE, 'meeting')]
    public function minutes(Request $request, Meeting $meeting, #[CurrentUser] User $user): Response
    {
        if (null !== $locked = $this->lockedByMinutes($meeting)) {
            return $locked;
        }
        if ($request->isMethod('POST')) {
            $this->assertToken($request, 'meeting-minutes');
            $input = $request->getPayload()->all('minutes');
            $postponed = $request->getPayload()->all('postponed');
            foreach ($meeting->getAgenda() as $item) {
                $text = trim((string) ($input[$item->getId() ?? 0] ?? ''));
                $item->setMinutes('' === $text ? null : mb_substr($text, 0, 50000));
                $item->setPostponed(isset($postponed[$item->getId() ?? 0]));
            }
            $notes = trim($request->getPayload()->getString('notes'));
            $meeting->setMinutesNotes('' === $notes ? null : mb_substr($notes, 0, 20000));
            $meeting->markHeld();
            $this->em->flush();
            $this->addFlash('success', 'flash.saved');

            return $this->redirectToRoute('meeting_show', ['id' => $meeting->getId()]);
        }

        return $this->render('meeting/minutes.html.twig', ['meeting' => $meeting] + $this->listContext($request, $user, $meeting));
    }

    #[Route('/{id<\d+>}/minutes/approve', name: 'meeting_approve', methods: ['POST'])]
    #[IsGranted(MeetingVoter::MANAGE, 'meeting')]
    #[IsCsrfTokenValid('meeting-approve')]
    public function approve(Meeting $meeting, #[CurrentUser] User $user): Response
    {
        if ($meeting->isMinutesApproved()) {
            $meeting->reopenMinutes();
        } elseif ($meeting->isCancelled() || !$meeting->hasBegun()) {
            $this->addFlash('error', 'meeting.minutes.approve_too_early');

            return $this->redirectToRoute('meeting_show', ['id' => $meeting->getId()]);
        } else {
            $meeting->approveMinutes($user);
        }
        $this->em->flush();
        $this->addFlash('success', 'flash.saved');

        return $this->redirectToRoute('meeting_show', ['id' => $meeting->getId()]);
    }

    /** Printable agenda and minutes (standalone page without navigation). */
    #[Route('/{id<\d+>}/print', name: 'meeting_print')]
    #[IsGranted(MeetingVoter::VIEW, 'meeting')]
    public function print(Meeting $meeting): Response
    {
        return $this->render('meeting/print.html.twig', ['meeting' => $meeting]);
    }

    /**
     * New agenda item; members without management rights submit a proposal.
     */
    #[Route('/{id<\d+>}/agenda/new', name: 'meeting_agenda_new')]
    #[IsGranted(MeetingVoter::VIEW, 'meeting')]
    public function agendaNew(Request $request, Meeting $meeting, #[CurrentUser] User $user, StoredFileRepository $files): Response
    {
        if (null !== $locked = $this->lockedByMinutes($meeting)) {
            return $locked;
        }
        $item = new AgendaItem($meeting);
        if (!$this->isGranted(MeetingVoter::MANAGE, $meeting)) {
            $item->propose($user);
        }

        return $this->handleAgendaForm($request, $user, $item, $files);
    }

    /**
     * Fills the agenda in one go: several titles (one per line) and/or the agenda of another meeting of the organization.
     */
    #[Route('/{id<\d+>}/agenda/fill', name: 'meeting_agenda_fill', methods: ['POST'])]
    #[IsGranted(MeetingVoter::MANAGE, 'meeting')]
    #[IsCsrfTokenValid('meeting-agenda')]
    public function agendaFill(Request $request, Meeting $meeting, TranslatorInterface $translator): Response
    {
        if (null !== $locked = $this->lockedByMinutes($meeting)) {
            return $locked;
        }
        $count = 0;
        // getString: "– keine –" sends an empty value, which getInt() rejects
        $source = $this->meetings->find((int) $request->getPayload()->getString('from'));
        if (null !== $source && $source !== $meeting && $source->getOrganization() === $meeting->getOrganization()) {
            $count += $meeting->copyAgendaFrom($source);
        }
        foreach (preg_split('/\R/', $request->getPayload()->getString('titles')) ?: [] as $line) {
            // numbering pasted along ("1.", "TOP 2:") would double the one shown anyway
            $title = trim((string) preg_replace('/^\s*(?:TOP\s*\d+\s*[:.)]?|\d+\s*[.)]|[-*•])\s+/iu', '', $line));
            if ('' !== $title && $count < 100) {
                $meeting->addAgendaItem(new AgendaItem($meeting)->setTitle(mb_substr($title, 0, 200)));
                ++$count;
            }
        }
        $this->em->flush();
        $this->addFlash(0 === $count ? 'error' : 'success', $translator->trans('meeting.agenda.filled', ['%count%' => $count]));

        return $this->redirectToRoute('meeting_show', ['id' => $meeting->getId(), '_fragment' => 'agenda']);
    }

    /**
     * Postponed items of earlier meetings: puts the chosen ones on this agenda or stops offering them.
     */
    #[Route('/{id<\d+>}/agenda/carry', name: 'meeting_agenda_carry', methods: ['POST'])]
    #[IsGranted(MeetingVoter::MANAGE, 'meeting')]
    #[IsCsrfTokenValid('meeting-agenda')]
    public function agendaCarry(Request $request, Meeting $meeting, TranslatorInterface $translator): Response
    {
        $drop = 'drop' === $request->getPayload()->getString('action');
        $chosen = array_map(intval(...), $request->getPayload()->all('items'));
        $count = 0;
        foreach ($meeting->isPlannable() ? $this->meetings->findPostponedItems($meeting) : [] as $item) {
            if (\in_array($item->getId(), $chosen, true)) {
                $drop ? $item->dropCarry() : $meeting->carryOver($item);
                ++$count;
            }
        }
        $this->em->flush();
        $this->addFlash(0 === $count ? 'error' : 'success', $translator->trans($drop ? 'meeting.agenda.carry.dropped' : 'meeting.agenda.filled', ['%count%' => $count]));

        return $this->redirectToRoute('meeting_show', ['id' => $meeting->getId(), '_fragment' => 'agenda']);
    }

    /** Marks an agenda item as postponed to the next meeting or takes that back. */
    #[Route('/agenda/{id<\d+>}/postpone', name: 'meeting_agenda_postpone', methods: ['POST'])]
    #[IsGranted(MeetingVoter::MANAGE, 'item')]
    #[IsCsrfTokenValid('meeting-agenda')]
    public function agendaPostpone(AgendaItem $item): Response
    {
        if (null !== $locked = $this->lockedByMinutes($item->getMeeting())) {
            return $locked;
        }
        $item->setPostponed(!$item->isPostponed());
        $this->em->flush();
        $this->addFlash('success', $item->isPostponed() ? 'meeting.agenda.postpone.done' : 'meeting.agenda.postpone.undone');

        return $this->redirectToRoute('meeting_show', ['id' => $item->getMeeting()->getId(), '_fragment' => 'agenda-'.$item->getId()]);
    }

    #[Route('/agenda/{id<\d+>}/edit', name: 'meeting_agenda_edit')]
    #[IsGranted(MeetingVoter::MANAGE, 'item')]
    public function agendaEdit(Request $request, AgendaItem $item, #[CurrentUser] User $user, StoredFileRepository $files): Response
    {
        if (null !== $locked = $this->lockedByMinutes($item->getMeeting())) {
            return $locked;
        }

        return $this->handleAgendaForm($request, $user, $item, $files);
    }

    #[Route('/agenda/{id<\d+>}/delete', name: 'meeting_agenda_delete', methods: ['POST'])]
    #[IsGranted(MeetingVoter::MANAGE, 'item')]
    #[IsCsrfTokenValid('meeting-agenda')]
    public function agendaDelete(AgendaItem $item): Response
    {
        $meeting = $item->getMeeting();
        if (null !== $locked = $this->lockedByMinutes($meeting)) {
            return $locked;
        }
        $meeting->removeAgendaItem($item);
        $this->em->flush();
        $this->addFlash('success', 'flash.deleted');

        return $this->redirectToRoute('meeting_show', ['id' => $meeting->getId(), '_fragment' => 'agenda']);
    }

    /** Moves an accepted agenda item one place up or down. */
    #[Route('/agenda/{id<\d+>}/move', name: 'meeting_agenda_move', methods: ['POST'])]
    #[IsGranted(MeetingVoter::MANAGE, 'item')]
    #[IsCsrfTokenValid('meeting-agenda')]
    public function agendaMove(Request $request, AgendaItem $item): Response
    {
        $meeting = $item->getMeeting();
        if (null !== $locked = $this->lockedByMinutes($meeting)) {
            return $locked;
        }
        $agenda = $meeting->getAgenda();
        $index = array_search($item, $agenda, true);
        $target = false === $index ? null : ($agenda[$index + ('up' === $request->getPayload()->getString('direction') ? -1 : 1)] ?? null);
        if (null !== $target) {
            $position = $item->getPosition();
            $item->setPosition($target->getPosition());
            $target->setPosition($position);
            $this->em->flush();
        }

        return $this->redirectToRoute('meeting_show', ['id' => $meeting->getId(), '_fragment' => 'agenda-'.$item->getId()]);
    }

    #[Route('/agenda/{id<\d+>}/accept', name: 'meeting_agenda_accept', methods: ['POST'])]
    #[IsGranted(MeetingVoter::MANAGE, 'item')]
    #[IsCsrfTokenValid('meeting-agenda')]
    public function agendaAccept(AgendaItem $item): Response
    {
        if (null !== $locked = $this->lockedByMinutes($item->getMeeting())) {
            return $locked;
        }
        $item->accept()->setPosition($item->getMeeting()->nextPosition());
        $this->em->flush();
        $this->addFlash('success', 'meeting.agenda.accepted');

        return $this->redirectToRoute('meeting_show', ['id' => $item->getMeeting()->getId(), '_fragment' => 'agenda']);
    }

    /**
     * @param array<string, mixed> $options
     */
    private function handleForm(Request $request, User $user, Meeting $meeting, array $options, ?Meeting $template = null): Response
    {
        $isNew = null === $meeting->getId();
        $form = $this->createForm(MeetingFormType::class, $meeting, $options + ['projects' => $this->projects->findVisibleFor($user, $meeting->getProject())]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            // The minute taker must belong to the organization
            if (null !== $meeting->getMinuteTaker() && null === $meeting->getOrganization()->getMembership($meeting->getMinuteTaker())) {
                $meeting->setMinuteTaker(null);
            }
            if (null !== $meeting->getProject() && null !== $meeting->getProject()->getOrganization() && $meeting->getProject()->getOrganization() !== $meeting->getOrganization()) {
                $meeting->setProject(null);
            }
            if ($isNew) {
                $this->em->persist($meeting);
                if (null !== $template && $template->getOrganization() === $meeting->getOrganization()) {
                    $meeting->copyAgendaFrom($template);
                }
            }
            $this->service->syncCalendar($meeting);
            $this->em->flush();
            $this->addFlash('success', 'flash.saved');

            return $this->redirectToRoute('meeting_show', ['id' => $meeting->getId()]);
        }

        return $this->render('meeting/form.html.twig', [
            'form' => $form,
            'meeting' => $isNew ? null : $meeting,
            'template' => $template,
        ] + $this->listContext($request, $user, $isNew ? null : $meeting));
    }

    private function handleAgendaForm(Request $request, User $user, AgendaItem $item, StoredFileRepository $files): Response
    {
        $meeting = $item->getMeeting();
        $isNew = null === $item->getId();
        $form = $this->createForm(AgendaItemFormType::class, $item, [
            'proposal' => $item->isProposed() && $isNew,
            'users' => $meeting->getOrganization()->getMembers(),
            'files' => $files->forOrganization($meeting->getOrganization()),
        ]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            if ($isNew) {
                $meeting->addAgendaItem($item);
                $this->em->persist($item);
            }
            $this->em->flush();
            $this->addFlash('success', $item->isProposed() ? 'meeting.agenda.proposed_flash' : 'flash.saved');

            return $this->redirectToRoute('meeting_show', ['id' => $meeting->getId(), '_fragment' => 'agenda']);
        }

        return $this->render('meeting/agenda_form.html.twig', [
            'form' => $form,
            'meeting' => $meeting,
            'item' => $isNew ? null : $item,
            'proposal' => $item->isProposed() && $isNew,
        ] + $this->listContext($request, $user, $meeting));
    }

    /**
     * Middle column: upcoming or past meetings.
     *
     * @return array<string, mixed>
     */
    private function listContext(Request $request, User $user, ?Meeting $current = null): array
    {
        $past = $request->query->getBoolean('past', null !== $current && $current->getStartsAt() < new \DateTimeImmutable('today'));

        return [
            'meetings' => $this->meetings->findForUser($user, $past, limit: 100),
            'past' => $past,
            'current' => $current,
        ];
    }

    private function assertToken(Request $request, string $id): void
    {
        if (!$this->isCsrfTokenValid($id, $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
    }
}
