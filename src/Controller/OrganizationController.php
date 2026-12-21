<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Facility;
use App\Entity\FacilityReport;
use App\Entity\Folder;
use App\Entity\Invitation;
use App\Entity\JoinRequest;
use App\Entity\Membership;
use App\Entity\Organization;
use App\Entity\Project;
use App\Entity\TextSnippet;
use App\Entity\User;
use App\Enum\Feature;
use App\Enum\OrganizationRole;
use App\Enum\TwoFactorPolicy;
use App\Form\InvitationFormType;
use App\Form\MembershipFormType;
use App\Form\OrganizationFormType;
use App\Mail\OrganizationMailer;
use App\Organization\HandoverService;
use App\Organization\OrganizationArchive;
use App\Organization\OrganizationKind;
use App\Repository\BlockedSenderRepository;
use App\Repository\ContactGroupRepository;
use App\Repository\FacilityReportRepository;
use App\Repository\FacilityRepository;
use App\Repository\InvitationRepository;
use App\Repository\MailAccountRepository;
use App\Repository\MailRuleRepository;
use App\Repository\OrganizationRepository;
use App\Repository\ProjectRepository;
use App\Repository\PublicSettingsRepository;
use App\Security\SecurityLog;
use App\Security\Voter\OrganizationVoter;
use App\Service\ImageUploader;
use App\Service\InvitationManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\String\Slugger\AsciiSlugger;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/organizations')]
final class OrganizationController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly OrganizationRepository $organizations,
        private readonly ImageUploader $uploader,
        private readonly SecurityLog $log,
    ) {
    }

    #[Route('', name: 'organization_index')]
    public function index(#[CurrentUser] User $user): Response
    {
        return $this->render('organization/index.html.twig', [
            'organizations' => $this->organizations->findForUser($user),
        ]);
    }

    #[Route('/new', name: 'organization_new')]
    public function new(Request $request, #[CurrentUser] User $user, TranslatorInterface $translator): Response
    {
        $organization = new Organization();
        // a template presets the areas (and later adds starting folders); the form can still change everything
        $kind = OrganizationKind::tryFrom($request->query->getString('kind'));
        if (null !== $kind) {
            $organization->setEnabledFeatures($kind->features());
        }
        $form = $this->createForm(OrganizationFormType::class, $organization);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->storeLogo($form, $organization);
            $organization->addMember($user, OrganizationRole::Admin);
            $this->em->persist($organization);
            if (null !== $kind && $organization->hasFeature(Feature::Files)) {
                foreach ($kind->folders() as $name) {
                    $this->em->persist((new Folder($organization, $user))->setName($translator->trans($name)));
                }
            }
            $this->em->flush();
            $this->addFlash('success', 'organization.created');

            return $this->redirectToRoute('organization_show', ['id' => $organization->getId()]);
        }

        return $this->render('organization/form.html.twig', [
            'organizations' => $this->organizations->findForUser($user),
            'organization' => null,
            'form' => $form,
            'kinds' => OrganizationKind::cases(),
            'kind' => $kind,
        ]);
    }

    /** Administration page in tabs: overview, members, mailbox, projects (Entscheidung 117). */
    #[Route('/{id<\d+>}/{tab<members|mailbox|projects>?overview}', name: 'organization_show')]
    #[IsGranted(OrganizationVoter::VIEW, 'organization')]
    public function show(Organization $organization, #[CurrentUser] User $user, InvitationRepository $invitations, MailAccountRepository $mailAccounts, MailRuleRepository $mailRules, BlockedSenderRepository $blockedSenders, ProjectRepository $projects, PublicSettingsRepository $publicSettings, string $tab = 'overview'): Response
    {
        if (('mailbox' === $tab && !$organization->hasFeature(Feature::Mail)) || ('projects' === $tab && !$organization->hasFeature(Feature::Projects))) {
            return $this->redirectToRoute('organization_show', ['id' => $organization->getId()]);
        }
        $inviteForm = $this->createForm(InvitationFormType::class, null, [
            'action' => $this->generateUrl('organization_invite', ['id' => $organization->getId()]),
        ]);

        return $this->render('organization/show.html.twig', [
            'organizations' => $this->organizations->findForUser($user),
            'organization' => $organization,
            'invitations' => $invitations->findPending($organization),
            'invite_form' => $inviteForm,
            'mail_accounts' => $mailAccounts->findForOrganization($organization),
            'mail_rules' => $mailRules->findForOrganization($organization),
            'blocked_senders' => $blockedSenders->findForOrganization($organization),
            'org_projects' => $projects->findBy(['organization' => $organization], ['name' => 'ASC']),
            'snippets' => $this->em->getRepository(TextSnippet::class)->findBy(['organization' => $organization], ['title' => 'ASC']),
            'join_requests' => $this->em->getRepository(JoinRequest::class)->findBy(['organization' => $organization], ['createdAt' => 'ASC']),
            'public_settings' => $publicSettings->findOneBy(['organization' => $organization]),
            'tab' => $tab,
        ]);
    }

    #[Route('/{id<\d+>}/edit', name: 'organization_edit')]
    #[IsGranted(OrganizationVoter::MANAGE, 'organization')]
    public function edit(Request $request, Organization $organization, #[CurrentUser] User $user, TranslatorInterface $translator): Response
    {
        $form = $this->createForm(OrganizationFormType::class, $organization);
        $policy = $organization->getTwoFactorPolicy();
        $form->handleRequest($request);
        // whoever requires two-factor login has it already – otherwise they would lock themselves out
        if ($form->isSubmitted() && TwoFactorPolicy::Off !== $organization->getTwoFactorPolicy() && !$user->isTotpAuthenticationEnabled()) {
            $form->get('twoFactorPolicy')->addError(new FormError($translator->trans('organization.two_factor.own_first')));
        }

        if ($form->isSubmitted() && $form->isValid()) {
            if ($policy !== $organization->getTwoFactorPolicy()) {
                $this->log->record('two_factor_policy', $user, $organization->getName().': '.$organization->getTwoFactorPolicy()->value);
            }
            $this->storeLogo($form, $organization);
            $this->em->flush();
            $this->addFlash('success', 'flash.saved');

            return $this->redirectToRoute('organization_show', ['id' => $organization->getId()]);
        }
        if ($form->isSubmitted()) {
            $this->em->refresh($organization);
        }

        return $this->render('organization/form.html.twig', [
            'organizations' => $this->organizations->findForUser($user),
            'organization' => $organization,
            'form' => $form,
        ]);
    }

    #[Route('/{id<\d+>}/delete', name: 'organization_delete', methods: ['POST'])]
    #[IsGranted(OrganizationVoter::MANAGE, 'organization')]
    #[IsCsrfTokenValid(new Expression('"delete-organization-" ~ args["organization"].getId()'))]
    public function delete(Organization $organization, #[CurrentUser] User $user): Response
    {
        $name = $organization->getName();
        $this->uploader->remove($organization->getLogo());
        $this->em->remove($organization);
        $this->em->flush();
        $this->log->record('organization_deleted', $user, $name);
        $this->addFlash('success', 'flash.deleted');

        return $this->redirectToRoute('organization_index');
    }

    /**
     * Role, function, term, voting right and (for guests) released projects of a membership.
     */
    #[Route('/{id<\d+>}/members/{membership<\d+>}/edit', name: 'organization_member_edit')]
    #[IsGranted(OrganizationVoter::MANAGE, 'organization')]
    public function editMember(Request $request, Organization $organization, Membership $membership, #[CurrentUser] User $user, ProjectRepository $projects): Response
    {
        $this->assertBelongs($organization, $membership);
        $wasAdmin = $membership->isAdmin();
        $oldRole = $membership->getRole();
        $choices = array_values(array_filter($projects->findBy(['organization' => $organization], ['name' => 'ASC']),
            static fn (Project $p): bool => !$p->isArchived() || $membership->getGuestProjects()->contains($p)));
        $form = $this->createForm(MembershipFormType::class, $membership, ['projects' => $choices]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            if ($wasAdmin && !$membership->isAdmin() && 0 === $organization->countAdmins()) {
                $this->em->refresh($membership);
                $this->addFlash('error', 'organization.last_admin');

                return $this->redirectToRoute('organization_show', ['id' => $organization->getId(), 'tab' => 'members']);
            }
            if (!$membership->isGuest()) {
                $membership->getGuestProjects()->clear();
            }
            $this->em->flush();
            if ($oldRole !== $membership->getRole()) {
                $this->log->record('role_changed', $membership->getUser(),
                    $organization->getName().': '.$oldRole->value.' → '.$membership->getRole()->value, $user);
            }
            $this->addFlash('success', 'flash.saved');

            return $this->redirectToRoute('organization_show', ['id' => $organization->getId(), 'tab' => 'members']);
        }

        return $this->render('organization/member.html.twig', [
            'organizations' => $this->organizations->findForUser($user),
            'organization' => $organization,
            'membership' => $membership,
            'form' => $form,
        ]);
    }

    /**
     * Change of term (e.g. after the elections in the facilities): one checklist with the steps and how far each is.
     */
    #[Route('/{id<\d+>}/term-change', name: 'organization_term_change')]
    #[IsGranted(OrganizationVoter::MANAGE, 'organization')]
    public function termChange(Organization $organization, #[CurrentUser] User $user, InvitationRepository $invitations, FacilityRepository $facilities,
        FacilityReportRepository $reports, PublicSettingsRepository $publicSettings): Response
    {
        $hasFacilities = $organization->hasFeature(Feature::Facilities) && $organization->hasFeature(Feature::Contacts);
        $all = $hasFacilities ? $facilities->findBy(['organization' => $organization]) : [];
        $settings = $publicSettings->forOrganization($organization);
        $soon = new \DateTimeImmutable('+2 months');

        return $this->render('organization/term_change.html.twig', [
            'organizations' => $this->organizations->findForUser($user),
            'organization' => $organization,
            'has_facilities' => $hasFacilities,
            'facility_count' => \count($all),
            'not_reported' => \count(array_filter($all, static fn (Facility $f): bool => !$f->isReportedThisTerm())),
            'reports' => \count(array_filter($reports->findPending($user), static fn (FacilityReport $r): bool => $r->getFacility()->getOrganization() === $organization)),
            'report_form' => $settings->offers('report') && null !== $settings->getSlug(),
            'term_start' => Facility::termStart(),
            'invitations' => \count($invitations->findPending($organization)),
            'ending' => $organization->getMemberships()->filter(static fn (Membership $m): bool => !$m->isGuest()
                && null !== $m->getTermEndsOn() && $m->getTermEndsOn() <= $soon)->getValues(),
            'without_term' => $organization->getMemberships()->filter(static fn (Membership $m): bool => $m->isFull() && null === $m->getTermEndsOn())->count(),
        ]);
    }

    /**
     * Archive of the organization as ZIP (members, resolutions, minutes, polls, handbook, files, contacts).
     */
    #[Route('/{id<\d+>}/archive', name: 'organization_archive')]
    #[IsGranted(OrganizationVoter::MANAGE, 'organization')]
    public function archive(Organization $organization, OrganizationArchive $archive, #[CurrentUser] User $user): Response
    {
        set_time_limit(300);
        $path = $archive->build($organization);
        $this->log->record('organization_archived', $user, $organization->getName());
        $this->em->flush();

        $response = new BinaryFileResponse($path);
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            (new AsciiSlugger('de'))->slug($organization->getName())->lower().'-archiv-'.date('Y-m-d').'.zip');
        $response->headers->set('Content-Type', 'application/zip');

        return $response->deleteFileAfterSend();
    }

    /**
     * Change of office: hands over assignments, tasks, rules, projects and minute taking of one person to another.
     */
    #[Route('/{id<\d+>}/handover', name: 'organization_handover')]
    #[IsGranted(OrganizationVoter::MANAGE, 'organization')]
    public function handover(Request $request, Organization $organization, #[CurrentUser] User $user, HandoverService $handover, TranslatorInterface $translator): Response
    {
        $payload = $request->getPayload();
        $from = null;
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('handover', $payload->getString('_token'))) {
                throw $this->createAccessDeniedException();
            }
            $from = $organization->getMemberships()->findFirst(static fn (int $k, Membership $m): bool => (string) $m->getId() === $payload->getString('from'));
            $to = $organization->getMemberships()->findFirst(static fn (int $k, Membership $m): bool => (string) $m->getId() === $payload->getString('to'));
            $scopes = array_values(array_filter($payload->all('scopes'), \is_string(...)));
            if (null === $from || null === $to || $from === $to || !$to->isFull() || [] === $scopes) {
                $this->addFlash('error', 'handover.invalid');
            } else {
                $counts = $handover->transfer($organization, $from->getUser(), $to->getUser(), $scopes);
                if ($payload->getBoolean('end_term') && $from->isActive()) {
                    $from->setTermEndsOn(new \DateTimeImmutable('yesterday'));
                }
                $this->em->flush();
                $this->addFlash('success', $translator->trans('handover.done_flash', [
                    '%from%' => $from->getUser()->getName(),
                    '%to%' => $to->getUser()->getName(),
                    '%count%' => array_sum($counts),
                ]));

                return $this->redirectToRoute('organization_show', ['id' => $organization->getId(), 'tab' => 'members']);
            }
        }

        return $this->render('organization/handover.html.twig', [
            'organizations' => $this->organizations->findForUser($user),
            'organization' => $organization,
            'scopes' => HandoverService::SCOPES,
            'preselected' => $request->query->getInt('from'),
        ]);
    }

    /**
     * Remove a member (admins) or leave the organization (any member for themselves).
     */
    #[Route('/{id<\d+>}/members/{membership<\d+>}/remove', name: 'organization_member_remove', methods: ['POST'])]
    #[IsGranted(OrganizationVoter::VIEW, 'organization')]
    #[IsCsrfTokenValid('member-remove')]
    public function removeMember(Organization $organization, Membership $membership, #[CurrentUser] User $user): Response
    {
        $this->assertBelongs($organization, $membership);
        $self = $membership->getUser() === $user;
        if (!$self) {
            $this->denyAccessUnlessGranted(OrganizationVoter::MANAGE, $organization);
        }
        if ($membership->isAdmin() && 1 === $organization->countAdmins()) {
            $this->addFlash('error', 'organization.last_admin');

            return $this->redirectToRoute('organization_show', ['id' => $organization->getId(), 'tab' => 'members']);
        }

        $organization->getMemberships()->removeElement($membership);
        $this->em->flush();
        $this->log->record('member_removed', $membership->getUser(), $organization->getName(), $user);
        $this->addFlash('success', $self ? 'organization.left' : 'organization.member_removed');

        return $self
            ? $this->redirectToRoute('organization_index')
            : $this->redirectToRoute('organization_show', ['id' => $organization->getId(), 'tab' => 'members']);
    }

    /**
     * Admins change several memberships at once: end the term today, give or take the voting right. The undo form
     * sends the previous values back as JSON (prev, with undo=1). Admins and oneself are left out of "end term".
     */
    #[Route('/{id<\d+>}/members/bulk', name: 'organization_members_bulk', methods: ['POST'])]
    #[IsGranted(OrganizationVoter::MANAGE, 'organization')]
    #[IsCsrfTokenValid('members-bulk')]
    public function membersBulk(Request $request, Organization $organization, #[CurrentUser] User $user): Response
    {
        $payload = $request->getPayload();
        $byId = [];
        foreach ($organization->getMemberships() as $membership) {
            $byId[(int) $membership->getId()] = $membership;
        }

        $previous = [];
        if ($payload->getBoolean('undo')) {
            $prev = json_decode($payload->getString('prev'), true);
            foreach (\is_array($prev) ? $prev : [] as $id => $values) {
                $membership = $byId[(int) $id] ?? null;
                if (null !== $membership && \is_array($values)) {
                    $term = \is_string($values['term'] ?? null) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $values['term']) : false;
                    $membership->setTermEndsOn(false === $term ? null : $term)->setVotingRight((bool) ($values['vote'] ?? false));
                    $previous[$id] = true;
                }
            }
            $this->em->flush();
            $this->addFlash([] === $previous ? 'info' : 'success', [] === $previous ? 'membership.bulk.none' : 'membership.bulk.undone');

            return $this->redirectToRoute('organization_show', ['id' => $organization->getId(), 'tab' => 'members']);
        }

        $action = $payload->getString('action');
        $today = new \DateTimeImmutable('today');
        foreach ($payload->all('ids') as $id) {
            $membership = $byId[(int) $id] ?? null;
            if (null === $membership || isset($previous[(int) $id])) {
                continue;
            }
            $before = ['term' => $membership->getTermEndsOn()?->format('Y-m-d'), 'vote' => $membership->hasVotingRight()];
            if ('end_term' === $action && !$membership->isFormer() && !$membership->isAdmin() && $membership->getUser() !== $user) {
                // ends with yesterday: from today on the person is a former member without access
                $membership->setTermEndsOn($today->modify('-1 day'));
            } elseif ('vote_on' === $action && $membership->isFull() && !$membership->hasVotingRight()) {
                $membership->setVotingRight(true);
            } elseif ('vote_off' === $action && $membership->hasVotingRight()) {
                $membership->setVotingRight(false);
            } else {
                continue;
            }
            $previous[(int) $id] = $before;
        }
        $this->em->flush();

        if ([] === $previous) {
            $this->addFlash('info', 'membership.bulk.none');
        } else {
            $this->log->record('members_bulk', null, $organization->getName().': '.$action.' ('.\count($previous).')', $user);
            $this->addFlash('undo_post', [
                'text' => 'membership.bulk.done.'.$action,
                'params' => ['%count%' => \count($previous)],
                'url' => $this->generateUrl('organization_members_bulk', ['id' => $organization->getId()]),
                'token' => 'members-bulk',
                'fields' => ['undo' => '1', 'prev' => json_encode($previous, \JSON_THROW_ON_ERROR)],
            ]);
        }

        return $this->redirectToRoute('organization_show', ['id' => $organization->getId(), 'tab' => 'members']);
    }

    #[Route('/{id<\d+>}/invite', name: 'organization_invite', methods: ['POST'])]
    #[IsGranted(OrganizationVoter::MANAGE, 'organization')]
    public function invite(Request $request, Organization $organization, #[CurrentUser] User $user, InvitationManager $invitations): Response
    {
        $form = $this->createForm(InvitationFormType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{email: string, role: OrganizationRole} $data */
            $data = $form->getData();
            $email = mb_strtolower(trim($data['email']));
            // guests and former members may be invited again (as members)
            $alreadyMember = array_any($organization->getMembers(), static fn (User $u): bool => $u->getEmail() === $email);

            if ($alreadyMember) {
                $this->addFlash('info', 'organization.already_member');
            } else {
                $invitation = $invitations->invite($organization, $email, $data['role'], $user);
                $this->addFlash('success', 'organization.invited');

                return $this->redirectToRoute('organization_invitation_send', ['id' => $organization->getId(), 'invitation' => $invitation->getId()]);
            }
        } else {
            $this->addFlash('error', 'organization.invite_invalid');
        }

        return $this->redirectToRoute('organization_show', ['id' => $organization->getId(), 'tab' => 'members']);
    }

    /**
     * Inviting many at once: pasted addresses, the representatives of the facilities or a distribution list.
     * Creates personal invitations and prepares one circular with the join link (invited addresses join without asking).
     */
    #[Route('/{id<\d+>}/invite-many', name: 'organization_invite_bulk')]
    #[IsGranted(OrganizationVoter::MANAGE, 'organization')]
    public function inviteMany(Request $request, Organization $organization, #[CurrentUser] User $user, InvitationManager $invitations, FacilityRepository $facilities, ContactGroupRepository $groups, OrganizationMailer $mailer, TranslatorInterface $translator): Response
    {
        $orgGroups = $organization->hasFeature(Feature::Contacts) ? $groups->findBy(['organization' => $organization], ['name' => 'ASC']) : [];
        $result = null;
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('invite-bulk', $request->getPayload()->getString('_token'))) {
                throw $this->createAccessDeniedException();
            }
            $payload = $request->getPayload();
            $text = $payload->getString('addresses');
            if ($payload->getBoolean('facilities')) {
                $text .= "\n".implode("\n", $facilities->addresses($organization, FacilityRepository::TO_ALL));
            }
            $group = array_find($orgGroups, static fn ($g): bool => $g->getId() === $payload->getInt('group'));
            if (null !== $group) {
                $text .= "\n".implode("\n", $group->getAddresses());
            }
            $role = OrganizationRole::tryFrom($payload->getString('role')) ?? OrganizationRole::Member;
            $result = $invitations->inviteMany($organization, InvitationManager::extractAddresses($text), $role, $user);
            if ([] !== $result['invited'] && null === $organization->getJoinToken()) {
                $organization->renewJoinToken();
            }
            $this->em->flush();
        }
        $mailbox = $mailer->account($organization, $user);
        $body = null === $organization->getJoinToken() ? '' : $invitations->bulkText($organization, $user);

        return $this->render('organization/invite_bulk.html.twig', [
            'organizations' => $this->organizations->findForUser($user),
            'organization' => $organization,
            'groups' => $orgGroups,
            'with_facilities' => $organization->hasFeature(Feature::Facilities) && $organization->hasFeature(Feature::Contacts),
            'roles' => [OrganizationRole::Member, OrganizationRole::Admin],
            'result' => $result,
            'text' => $body,
            'compose_url' => null === $mailbox || null === $result || [] === $result['invited'] ? null : $this->generateUrl('mail_compose', [
                'account' => $mailbox->getId(),
                'to' => implode(', ', $result['invited']),
                'subject' => $translator->trans('invitation.send.subject', ['%organization%' => $organization->getName()]),
                'body' => $body,
                'circular' => 1,
            ]),
        ]);
    }

    /**
     * "Send invitation": Rokoso sends no email itself, the admin passes the link on personally –
     * from the organization's mailbox (prefilled email) or by copying the prepared text.
     */
    #[Route('/{id<\d+>}/invitations/{invitation<\d+>}', name: 'organization_invitation_send')]
    #[IsGranted(OrganizationVoter::MANAGE, 'organization')]
    public function sendInvitation(Organization $organization, Invitation $invitation, #[CurrentUser] User $user, InvitationManager $invitations, OrganizationMailer $mailer): Response
    {
        if ($invitation->getOrganization() !== $organization || $invitation->isExpired()) {
            throw $this->createNotFoundException();
        }
        $mailbox = $mailer->account($organization, $user);
        $subject = $invitations->subject($invitation);
        $text = $invitations->text($invitation, $user);

        return $this->render('organization/invitation.html.twig', [
            'organizations' => $this->organizations->findForUser($user),
            'organization' => $organization,
            'invitation' => $invitation,
            'has_account' => $invitations->hasAccount($invitation),
            'valid_until' => InvitationManager::validUntil($invitation),
            'url' => $invitations->url($invitation),
            'text' => $text,
            'mailbox' => $mailbox,
            'compose_url' => null === $mailbox ? null : $this->generateUrl('mail_compose', [
                'account' => $mailbox->getId(),
                'to' => $invitation->getEmail(),
                'subject' => $subject,
                'body' => $text,
            ]),
        ]);
    }

    #[Route('/{id<\d+>}/invitations/{invitation<\d+>}/revoke', name: 'organization_invitation_revoke', methods: ['POST'])]
    #[IsGranted(OrganizationVoter::MANAGE, 'organization')]
    #[IsCsrfTokenValid('invitation-revoke')]
    public function revokeInvitation(Organization $organization, Invitation $invitation, InvitationManager $invitations): Response
    {
        if ($invitation->getOrganization() !== $organization) {
            throw $this->createNotFoundException();
        }
        $invitations->revoke($invitation);
        $this->addFlash('success', 'organization.invitation_revoked');

        return $this->redirectToRoute('organization_show', ['id' => $organization->getId(), 'tab' => 'members']);
    }

    /**
     * @param FormInterface<Organization> $form
     */
    private function storeLogo(FormInterface $form, Organization $organization): void
    {
        $file = $form->get('logoFile')->getData();
        if ($file instanceof UploadedFile) {
            $organization->setLogo($this->uploader->store($file, 'logos', $organization->getLogo()));
        } elseif (true === $form->get('removeLogo')->getData()) {
            $this->uploader->remove($organization->getLogo());
            $organization->setLogo(null);
        }
    }

    private function assertBelongs(Organization $organization, Membership $membership): void
    {
        if ($membership->getOrganization() !== $organization) {
            throw $this->createNotFoundException();
        }
    }
}
