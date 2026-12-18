<?php

declare(strict_types=1);

namespace App\Controller;

use App\Community\CommunityLoginLinks;
use App\Community\Gravatar;
use App\Community\Viewer;
use App\Entity\CommunityMember;
use App\Entity\User;
use App\Enum\NotificationEmail;
use App\Form\Community\AvatarType;
use App\Form\Community\JoinType;
use App\Form\Community\LinkRequestType;
use App\Form\Community\PasswordType;
use App\Form\Community\PreferencesType;
use App\Form\Community\SignupType;
use App\Participation\PublicGuard;
use App\Repository\CommunityMemberRepository;
use App\Repository\UserRepository;
use App\Security\SecurityLog;
use App\Service\ImageUploader;
use Scheb\TwoFactorBundle\Security\Authentication\Token\TwoFactorTokenInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;
use Symfony\Component\Security\Http\Util\TargetPathTrait;

/**
 * Accounts of the public forum: sign-up with email address, sign-in by password or link,
 * forum profile for existing accounts, preferences and unsubscribing from mails.
 */
#[Route('/p/{slug<[a-z0-9-]+>}/forum')]
final class CommunityAccountController extends AbstractCommunityController
{
    use TargetPathTrait;

    private const string PROFILE_SESSION = 'community_profile';

    #[Route('/registrieren', name: 'community_signup', methods: ['GET', 'POST'])]
    public function signup(Request $request, string $slug, PublicGuard $guard, CommunityLoginLinks $links): Response
    {
        $viewer = $this->context->viewer($slug);
        if ($viewer->loggedIn) {
            return $this->redirectToRoute(null === $viewer->member ? 'community_join' : 'community_index', ['slug' => $slug]);
        }
        // with an invitation to a closed group people may sign up even when the forum takes no new sign-ups
        if (!$viewer->settings->isForumSignup() && null === $this->pendingInvite($request, $viewer)) {
            return $this->message($viewer, 'community.signup.title', 'community.signup.closed');
        }
        $form = $this->createForm(SignupType::class);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid() && $this->passes($viewer, $form, $guard, $request)) {
            $username = mb_strtolower((string) $form->get('username')->getData());
            if (!$this->context->isUsernameFree($viewer->getOrganization(), $username)) {
                $form->get('username')->addError(new FormError($this->translator->trans('community.username_taken')));
            } else {
                $name = trim((string) $form->get('name')->getData());
                // the same answer for known and new addresses; known ones get a normal sign-in link
                $links->sendSignup($viewer->settings, (string) $form->get('email')->getData(), [
                    'username' => $username,
                    'name' => '' === $name ? null : $name,
                    'notify' => (bool) $form->get('notify')->getData(),
                ]);

                // redirect after POST: Turbo only follows redirects, a 200 answer would leave the form on screen
                return $this->redirectToRoute('community_check_mail', ['slug' => $slug, 'kind' => 'registrieren']);
            }
        }

        return $this->forum($viewer, 'community/signup.html.twig', ['form' => $form], $this->status($form));
    }

    #[Route('/anmelden', name: 'community_login', methods: ['GET', 'POST'])]
    public function login(Request $request, string $slug, PublicGuard $guard, CommunityLoginLinks $links, UserRepository $users, AuthenticationUtils $authentication): Response
    {
        $viewer = $this->context->viewer($slug);
        if ($viewer->loggedIn) {
            return null === $viewer->member
                ? $this->redirectToRoute('community_join', ['slug' => $slug, 'next' => $request->query->getString('next')])
                : $this->redirect($this->next($request, $viewer));
        }
        $form = $this->createForm(LinkRequestType::class);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid() && $this->passes($viewer, $form, $guard, $request)) {
            $user = $users->findOneByEmail((string) $form->get('email')->getData());
            if (null !== $user && $user->isActive()) {
                $links->send($viewer->settings, $user);
            }

            return $this->redirectToRoute('community_check_mail', ['slug' => $slug, 'kind' => 'anmelden']);
        }

        return $this->forum($viewer, 'community/login.html.twig', [
            'form' => $form,
            'error' => $authentication->getLastAuthenticationError(),
            'last_username' => $authentication->getLastUsername(),
            'target' => $this->next($request, $viewer),
        ], $this->status($form));
    }

    /** Answer after asking for a sign-up or sign-in link (the same for known and unknown addresses). */
    #[Route('/link-verschickt/{kind<registrieren|anmelden>}', name: 'community_check_mail', methods: ['GET'])]
    public function checkMail(string $slug, string $kind): Response
    {
        $viewer = $this->context->viewer($slug);

        return 'registrieren' === $kind
            ? $this->message($viewer, 'community.signup.title', 'community.signup.check_mail')
            : $this->message($viewer, 'community.login.title', 'community.login.check_mail');
    }

    /**
     * Sign-in link from the mail: GET only shows a button (mail scanners open links), POST signs in.
     */
    #[Route('/link/{token<[a-f0-9]{48}>}', name: 'community_link', methods: ['GET', 'POST'])]
    public function link(Request $request, string $slug, string $token, CommunityLoginLinks $links, UserRepository $users, CommunityMemberRepository $members, Security $security): Response
    {
        $viewer = $this->context->viewer($slug);
        $data = $links->peek($token);
        if (null === $data || $data['slug'] !== $slug) {
            return $this->message($viewer, 'community.link.title', 'community.link.invalid', Response::HTTP_NOT_FOUND);
        }
        if (!$request->isMethod('POST')) {
            return $this->forum($viewer, 'community/link.html.twig', ['token' => $token, 'signup' => null !== $data['profile']]);
        }
        $this->checkToken($request, 'community-link');
        $data = $links->consume($token);
        if (null === $data) {
            return $this->message($viewer, 'community.link.title', 'community.link.invalid', Response::HTTP_NOT_FOUND);
        }

        $user = null === $data['user'] ? $users->findOneByEmail($data['email']) : $users->find($data['user']);
        if (null === $user && null !== $data['profile']) {
            $user = (new User())->setEmail($data['email'])->setName($data['profile']['name'] ?? $data['profile']['username'])->setPassword('');
            $this->em->persist($user);
        }
        if (null === $user || !$user->isActive() || mb_strtolower($user->getEmail()) !== $data['email']) {
            return $this->message($viewer, 'community.link.title', 'community.link.invalid', Response::HTTP_NOT_FOUND);
        }
        $user->setVerified(true);

        $organization = $viewer->getOrganization();
        $profile = $data['profile'];
        if (null !== $profile && null === $members->findForUser($organization, $user)) {
            if ($this->context->isUsernameFree($organization, $profile['username'])) {
                $this->createMember($viewer, $user, $profile['username'], $profile['name'], $profile['notify']);
            } else {
                $request->getSession()->set(self::PROFILE_SESSION, $profile);
            }
        }
        $this->em->flush();

        $target = null === $members->findForUser($organization, $user)
            ? $this->generateUrl('community_join', ['slug' => $slug])
            : ($this->pendingInvite($request, $viewer) ?? $this->generateUrl('community_index', ['slug' => $slug]));
        $security->login($user, 'form_login', 'main');
        if ($security->getToken() instanceof TwoFactorTokenInterface) {
            // the second factor is still asked for; then on to the forum
            $this->saveTargetPath($request->getSession(), 'main', $target);

            return $this->redirectToRoute('2fa_login');
        }

        return $this->redirect($target);
    }

    /** Forum profile for an existing (or just confirmed) account. */
    #[Route('/beitreten', name: 'community_join', methods: ['GET', 'POST'])]
    public function join(Request $request, string $slug): Response
    {
        $viewer = $this->context->viewer($slug);
        if (null !== $viewer->member) {
            return $this->redirect($this->next($request, $viewer));
        }
        $user = $this->context->account();
        if (null === $user) {
            return $this->redirectToRoute('community_login', ['slug' => $slug, 'next' => $request->query->getString('next')]);
        }
        $organization = $viewer->getOrganization();
        if (!$viewer->settings->isForumSignup() && null === $organization->getMembership($user) && null === $this->pendingInvite($request, $viewer)) {
            return $this->message($viewer, 'community.join.title', 'community.join.closed');
        }
        /** @var array{username?: string, name?: ?string, notify?: bool} $profile */
        $profile = (array) $request->getSession()->get(self::PROFILE_SESSION, []);
        $suggestion = CommunityMember::suggestUsername($profile['username'] ?? ($user->getName() ?: strstr($user->getEmail(), '@', true) ?: 'user'));
        for ($i = 2; !$this->context->isUsernameFree($organization, $suggestion) && $i < 100; ++$i) {
            $suggestion = mb_substr(CommunityMember::suggestUsername($suggestion), 0, 17).$i;
        }
        $form = $this->createForm(JoinType::class, [
            'username' => $suggestion,
            'name' => $profile['name'] ?? $user->getName(),
            'notify' => $profile['notify'] ?? false,
        ]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $username = mb_strtolower((string) $form->get('username')->getData());
            if ($this->context->isUsernameFree($organization, $username)) {
                $name = trim((string) $form->get('name')->getData());
                $this->createMember($viewer, $user, $username, '' === $name ? null : $name, (bool) $form->get('notify')->getData());
                $this->em->flush();
                $request->getSession()->remove(self::PROFILE_SESSION);
                $this->addFlash('success', 'community.flash.joined');

                return $this->redirect($this->next($request, $viewer));
            }
            $form->get('username')->addError(new FormError($this->translator->trans('community.username_taken')));
        }

        return $this->forum($viewer, 'community/join.html.twig', ['form' => $form, 'account' => $user], $this->status($form));
    }

    #[Route('/einstellungen', name: 'community_preferences', methods: ['GET', 'POST'])]
    public function preferences(Request $request, string $slug): Response
    {
        $viewer = $this->context->viewer($slug);
        if (null !== $redirect = $this->needsProfile($viewer, $request)) {
            return $redirect;
        }
        $member = $viewer->member;
        \assert(null !== $member);
        $form = $this->createForm(PreferencesType::class, $member);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->em->flush();
            $this->addFlash('success', 'flash.saved');

            return $this->redirectToRoute('community_preferences', ['slug' => $slug]);
        }
        if ($form->isSubmitted()) {
            $this->em->refresh($member);
        }

        return $this->forum($viewer, 'community/preferences.html.twig', [
            'form' => $form,
            'avatar_form' => $this->createForm(AvatarType::class, null, ['action' => $this->generateUrl('community_avatar', ['slug' => $slug])]),
        ], $this->status($form));
    }

    /**
     * Picture of the forum profile: upload, remove (action=remove) or take over from Gravatar (action=gravatar,
     * only on request – Gravatar learns the hash of the address, visitors never load anything from there).
     */
    #[Route('/einstellungen/bild', name: 'community_avatar', methods: ['POST'])]
    public function avatar(Request $request, string $slug, ImageUploader $images, Gravatar $gravatar): Response
    {
        $viewer = $this->context->viewer($slug);
        if (null !== $redirect = $this->needsProfile($viewer, $request)) {
            return $redirect;
        }
        $member = $viewer->member;
        \assert(null !== $member);
        $back = $this->redirectToRoute('community_preferences', ['slug' => $slug]);
        $action = $request->request->getString('action');

        if ('remove' === $action || 'gravatar' === $action) {
            $this->checkToken($request, 'community-avatar');
            if ('remove' === $action) {
                $images->remove($member->getAvatar());
                $member->setAvatar(null);
                $this->addFlash('success', 'community.avatar.removed');
            } else {
                $path = $gravatar->import($member->getUser()->getEmail(), 'avatars', $member->getAvatar());
                if (null === $path) {
                    $this->addFlash('error', 'community.avatar.gravatar_none');

                    return $back;
                }
                $member->setAvatar($path);
                $this->addFlash('success', 'community.avatar.saved');
            }
            $this->em->flush();

            return $back;
        }

        $form = $this->createForm(AvatarType::class);
        $form->handleRequest($request);
        if (!$form->isSubmitted() || !$form->isValid()) {
            $errors = $form->getErrors(true);
            $error = \count($errors) > 0 ? $errors[0] : null;
            $this->addFlash('error', $error instanceof FormError ? $error->getMessage() : 'community.avatar.missing');

            return $back;
        }
        $file = $form->get('file')->getData();
        \assert($file instanceof UploadedFile);
        $member->setAvatar($images->store($file, 'avatars', $member->getAvatar()));
        $this->em->flush();
        $this->addFlash('success', 'community.avatar.saved');

        return $back;
    }

    /**
     * Sets or changes the password of the account, so that it can also sign in without a mail link (in the forum and in the app).
     * Accounts from a sign-up link have none yet: they only choose a new one, being signed in by the link already.
     */
    #[Route('/einstellungen/passwort', name: 'community_password', methods: ['GET', 'POST'])]
    public function password(Request $request, string $slug, UserPasswordHasherInterface $hasher, SecurityLog $log): Response
    {
        $viewer = $this->context->viewer($slug);
        if (null !== $redirect = $this->needsProfile($viewer, $request)) {
            return $redirect;
        }
        $user = $this->context->account();
        \assert(null !== $user);
        $hasPassword = '' !== $user->getPassword();
        $form = $this->createForm(PasswordType::class, null, ['has_password' => $hasPassword]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $user->setPassword($hasher->hashPassword($user, (string) $form->get('plainPassword')->getData()));
            $this->em->flush();
            $log->record($hasPassword ? 'password_changed' : 'password_set', $user);
            $this->addFlash('success', $hasPassword ? 'community.password.changed' : 'community.password.saved');

            return $this->redirectToRoute('community_preferences', ['slug' => $slug]);
        }

        return $this->forum($viewer, 'community/password.html.twig', ['form' => $form, 'has_password' => $hasPassword], $this->status($form));
    }

    /** Removes the forum profile: posts stay, without name (like deleting an account in Discourse). */
    #[Route('/einstellungen/profil-loeschen', name: 'community_leave', methods: ['POST'])]
    public function leave(Request $request, string $slug, CommunityMemberRepository $members): Response
    {
        $viewer = $this->context->viewer($slug);
        if (null !== $redirect = $this->needsProfile($viewer, $request)) {
            return $redirect;
        }
        $this->checkToken($request, 'community-leave');
        \assert(null !== $viewer->member);
        $members->anonymize($viewer->member);
        $this->em->flush();
        $this->addFlash('success', 'community.flash.left');

        return $this->redirectToRoute('community_index', ['slug' => $slug]);
    }

    /**
     * Turns forum mails off from a signed mail link, without signing in.
     * Mail programs send the one-click POST (RFC 8058) directly, hence no CSRF token; the signature protects it.
     */
    #[Route('/abmelden/{id<\d+>}', name: 'community_unsubscribe', methods: ['GET', 'POST'])]
    public function unsubscribe(Request $request, string $slug, int $id, CommunityMemberRepository $members, UriSigner $signer): Response
    {
        $viewer = $this->context->viewer($slug);
        $member = $members->find($id);
        if (null === $member || !$signer->checkRequest($request) || $member->isDeleted() || $member->getOrganization() !== $viewer->getOrganization()
            || $request->query->getString('email') !== mb_strtolower($member->getUser()->getEmail())) {
            throw $this->createNotFoundException();
        }
        if ($request->isMethod('POST')) {
            $member->setEmail(NotificationEmail::Off);
            $this->em->flush();

            return $this->message($viewer, 'community.unsubscribe.title', 'community.unsubscribe.done');
        }

        return $this->forum($viewer, 'community/unsubscribe.html.twig', ['member' => $member]);
    }

    private function createMember(Viewer $viewer, User $user, string $username, ?string $name, bool $notify): CommunityMember
    {
        $member = $this->context->join($viewer->settings, $user, $username, $name);
        $member->setEmail($notify ? NotificationEmail::Daily : NotificationEmail::Off);

        return $member;
    }

    /**
     * @param FormInterface<mixed> $form
     */
    private function passes(Viewer $viewer, FormInterface $form, PublicGuard $guard, Request $request): bool
    {
        $error = $guard->check($viewer->settings, $form, $request->getClientIp());
        if (null === $error) {
            return true;
        }
        $this->em->flush();
        $form->addError(new FormError($this->translator->trans($error)));

        return false;
    }

    private function message(Viewer $viewer, string $title, string $text, int $status = Response::HTTP_OK): Response
    {
        return $this->forum($viewer, 'community/message.html.twig', ['title' => $title, 'text' => $text], new Response(null, $status));
    }
}
