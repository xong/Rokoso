<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\MailAccount;
use App\Entity\Organization;
use App\Entity\User;
use App\Form\MailAccountFormType;
use App\Mail\MailboxReader;
use App\Mail\MailReplyAddresses;
use App\Mail\MailSynchronizer;
use App\Mail\SmtpTransportFactory;
use App\Repository\MailAccountRepository;
use App\Repository\OrganizationRepository;
use App\Security\Voter\MailAccountVoter;
use App\Security\Voter\OrganizationVoter;
use App\Service\SecretBox;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Mail accounts are managed by organization administrators (shown on the organization page).
 */
final class MailAccountController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly SecretBox $secretBox,
        private readonly OrganizationRepository $organizations,
    ) {
    }

    #[Route('/organizations/{id<\d+>}/mail-accounts/new', name: 'mail_account_new')]
    #[IsGranted(OrganizationVoter::MANAGE, 'organization')]
    public function new(Request $request, Organization $organization, #[CurrentUser] User $user): Response
    {
        $account = new MailAccount($organization);
        $form = $this->createForm(MailAccountFormType::class, $account, ['is_new' => true]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->storePasswords($form, $account);
            $this->em->persist($account);
            $this->em->flush();
            $this->addFlash('success', 'mail_account.created');

            return $this->redirectToRoute('mail_account_edit', ['id' => $account->getId()]);
        }

        return $this->render('mail_account/form.html.twig', [
            'organizations' => $this->organizations->findForUser($user),
            'organization' => $organization,
            'account' => null,
            'form' => $form,
        ]);
    }

    #[Route('/mail-accounts/{id<\d+>}/edit', name: 'mail_account_edit')]
    #[IsGranted(MailAccountVoter::MANAGE, 'account')]
    public function edit(Request $request, MailAccount $account, #[CurrentUser] User $user, MailAccountRepository $accounts): Response
    {
        $form = $this->createForm(MailAccountFormType::class, $account);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->storePasswords($form, $account);
            $this->em->flush();
            $this->addFlash('success', 'flash.saved');

            return $this->redirectToRoute('mail_account_edit', ['id' => $account->getId()]);
        }
        if ($form->isSubmitted()) {
            $this->em->refresh($account);
        }

        $replyAccount = null;
        foreach ($accounts->findBy(['organization' => $account->getOrganization()]) as $other) {
            if ($other !== $account && $other->isReplyByMail()) {
                $replyAccount = $other;
            }
        }

        return $this->render('mail_account/form.html.twig', [
            'organizations' => $this->organizations->findForUser($user),
            'organization' => $account->getOrganization(),
            'account' => $account,
            'form' => $form,
            'reply_account' => $replyAccount,
        ]);
    }

    #[Route('/mail-accounts/{id<\d+>}/test', name: 'mail_account_test', methods: ['POST'])]
    #[IsGranted(MailAccountVoter::MANAGE, 'account')]
    #[IsCsrfTokenValid('mail-account-test')]
    public function test(MailAccount $account, MailboxReader $reader, SmtpTransportFactory $smtp, TranslatorInterface $translator): Response
    {
        foreach (['imap' => static fn () => $reader->test($account), 'smtp' => static fn () => $smtp->test($account)] as $protocol => $check) {
            try {
                $check();
                if ('smtp' === $protocol) {
                    $account->setLastSendError(null);
                    $this->em->flush();
                }
                $this->addFlash('success', $translator->trans('mail_account.test_ok', ['%protocol%' => strtoupper($protocol)]));
            } catch (\Throwable $e) {
                $this->addFlash('error', $translator->trans('mail_account.test_failed', ['%protocol%' => strtoupper($protocol), '%error%' => $e->getMessage()]));
            }
        }

        return $this->redirectToRoute('mail_account_edit', ['id' => $account->getId()]);
    }

    /**
     * Plus-address test (Entscheidung 115): a mail through the mailbox's own SMTP to "address+t<code>@…".
     * Fetching finds it ({@see MailReplyAddresses}); the link in it confirms it by hand.
     */
    #[Route('/mail-accounts/{id<\d+>}/plus-test', name: 'mail_account_plus_test', methods: ['POST'])]
    #[IsGranted(MailAccountVoter::MANAGE, 'account')]
    #[IsCsrfTokenValid('mail-account-plus')]
    public function plusTest(MailAccount $account, MailReplyAddresses $replies, SmtpTransportFactory $smtp, TranslatorInterface $translator): Response
    {
        $address = $replies->testAddress($account);
        $url = $this->generateUrl('mail_account_plus_confirm', ['id' => $account->getId(), 'code' => $account->getPlusTestCode()], UrlGeneratorInterface::ABSOLUTE_URL);
        $email = (new Email())
            ->from(new Address($account->getEmailAddress(), (string) $account->getSenderName()))
            ->to($address)
            ->subject($translator->trans('mail_account.plus.mail_subject'))
            ->text($translator->trans('mail_account.plus.mail_body', ['%address%' => $address, '%url%' => $url]));
        try {
            $smtp->create($account)->send($email);
            $this->addFlash('success', 'mail_account.plus.test_sent');
        } catch (\Throwable $e) {
            $this->addFlash('error', $translator->trans('mail_account.plus.test_failed', ['%error%' => $e->getMessage()]));
        }
        $this->em->flush();

        return $this->redirect($this->generateUrl('mail_account_edit', ['id' => $account->getId()]).'#plus');
    }

    #[Route('/mail-accounts/{id<\d+>}/plus-check', name: 'mail_account_plus_check', methods: ['POST'])]
    #[IsGranted(MailAccountVoter::MANAGE, 'account')]
    #[IsCsrfTokenValid('mail-account-plus')]
    public function plusCheck(MailAccount $account, MailSynchronizer $synchronizer): Response
    {
        $synchronizer->sync($account);
        $this->addFlash($account->isPlusVerified() ? 'success' : 'info', $account->isPlusVerified() ? 'mail_account.plus.arrived' : 'mail_account.plus.not_arrived');

        return $this->redirect($this->generateUrl('mail_account_edit', ['id' => $account->getId()]).'#plus');
    }

    /** Link in the test mail: it arrived. */
    #[Route('/mail-accounts/{id<\d+>}/plus/{code<[0-9a-f]{16}>}', name: 'mail_account_plus_confirm', methods: ['GET'])]
    #[IsGranted(MailAccountVoter::MANAGE, 'account')]
    public function plusConfirm(MailAccount $account, string $code): Response
    {
        if ($account->verifyPlus($code)) {
            $this->em->flush();
            $this->addFlash('success', 'mail_account.plus.confirmed');
        } elseif (!$account->isPlusVerified()) {
            $this->addFlash('error', 'mail_account.plus.confirm_invalid');
        }

        return $this->redirect($this->generateUrl('mail_account_edit', ['id' => $account->getId()]).'#plus');
    }

    /** One mailbox per organization receives the answers: switching it on here switches the others off. */
    #[Route('/mail-accounts/{id<\d+>}/reply-by-mail', name: 'mail_account_reply', methods: ['POST'])]
    #[IsGranted(MailAccountVoter::MANAGE, 'account')]
    #[IsCsrfTokenValid('mail-account-plus')]
    public function replyByMail(Request $request, MailAccount $account, MailAccountRepository $accounts): Response
    {
        $on = $request->getPayload()->getBoolean('enabled') && $account->isPlusVerified();
        if ($on) {
            foreach ($accounts->findBy(['organization' => $account->getOrganization()]) as $other) {
                $other->setReplyByMail(false);
            }
        }
        $account->setReplyByMail($on);
        $this->em->flush();
        $this->addFlash('success', $on ? 'mail_account.plus.enabled_flash' : 'mail_account.plus.disabled_flash');

        return $this->redirect($this->generateUrl('mail_account_edit', ['id' => $account->getId()]).'#plus');
    }

    #[Route('/mail-accounts/{id<\d+>}/delete', name: 'mail_account_delete', methods: ['POST'])]
    #[IsGranted(MailAccountVoter::MANAGE, 'account')]
    #[IsCsrfTokenValid(new Expression('"delete-mail-account-" ~ args["account"].getId()'))]
    public function delete(#[MapEntity] MailAccount $account): Response
    {
        $organization = $account->getOrganization();
        $this->em->remove($account);
        $this->em->flush();
        $this->addFlash('success', 'flash.deleted');

        return $this->redirectToRoute('organization_show', ['id' => $organization->getId(), 'tab' => 'mailbox']);
    }

    /**
     * @param FormInterface<MailAccount> $form
     */
    private function storePasswords(FormInterface $form, MailAccount $account): void
    {
        $imap = (string) $form->get('imapPasswordPlain')->getData();
        if ('' !== $imap) {
            $account->setImapPassword($this->secretBox->encrypt($imap));
        }
        $smtp = (string) $form->get('smtpPasswordPlain')->getData();
        if ('' !== $smtp) {
            $account->setSmtpPassword($this->secretBox->encrypt($smtp));
        }
    }
}
