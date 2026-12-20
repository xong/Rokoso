<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Passkey;
use App\Entity\User;
use App\Security\PasskeyException;
use App\Security\Passkeys;
use App\Security\SecurityLog;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

/**
 * Profile → Sicherheit → Passkeys: add (navigator.credentials.create() in the passkey controller) and remove.
 */
#[Route('/profile/security/passkeys')]
final class ProfilePasskeyController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $em, private readonly SecurityLog $log)
    {
    }

    #[Route('/options', name: 'profile_passkey_options', methods: ['GET'])]
    public function options(Request $request, #[CurrentUser] User $user, Passkeys $passkeys): Response
    {
        $response = JsonResponse::fromJsonString($passkeys->creationOptions($user, $request));
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }

    #[Route('', name: 'profile_passkey_add', methods: ['POST'])]
    #[IsCsrfTokenValid('passkey-add')]
    public function add(Request $request, #[CurrentUser] User $user, Passkeys $passkeys, LoggerInterface $logger): Response
    {
        $name = trim($request->getPayload()->getString('name'));
        try {
            $passkey = $passkeys->register($user, $request->getPayload()->getString('credential'), '' !== $name ? $name : 'Passkey', $request);
            $this->log->record('passkey_added', $user, $passkey->getName());
            $this->addFlash('success', 'passkey.added');
        } catch (PasskeyException $e) {
            $logger->info('Passkey registration failed: {message}', ['message' => $e->getMessage()]);
            $this->addFlash('error', 'passkey.add_failed');
        }

        return $this->redirectToRoute('profile_security', ['_fragment' => 'passkeys-heading']);
    }

    #[Route('/{id}/delete', name: 'profile_passkey_delete', methods: ['POST'])]
    #[IsCsrfTokenValid('passkey-delete')]
    public function delete(Passkey $passkey, #[CurrentUser] User $user): Response
    {
        if ($passkey->getUser() !== $user) {
            throw $this->createNotFoundException();
        }
        $this->log->record('passkey_removed', $user, $passkey->getName());
        $this->em->remove($passkey);
        $this->em->flush();
        $this->addFlash('success', 'passkey.removed');

        return $this->redirectToRoute('profile_security', ['_fragment' => 'passkeys-heading']);
    }
}
