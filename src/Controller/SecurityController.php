<?php

declare(strict_types=1);

namespace App\Controller;

use App\Security\Passkeys;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

final class SecurityController extends AbstractController
{
    #[Route('/login', name: 'app_login')]
    public function login(AuthenticationUtils $authenticationUtils): Response
    {
        if ($this->getUser()) {
            return $this->redirectToRoute('mail_inbox');
        }

        return $this->render('security/login.html.twig', [
            'last_username' => $authenticationUtils->getLastUsername(),
            'error' => $authenticationUtils->getLastAuthenticationError(),
        ]);
    }

    /** Options for navigator.credentials.get(); the answer goes to app_login_passkey (PasskeyAuthenticator). */
    #[Route('/login/passkey/options', name: 'app_login_passkey_options', methods: ['GET'])]
    public function passkeyOptions(Request $request, Passkeys $passkeys): Response
    {
        $response = JsonResponse::fromJsonString($passkeys->requestOptions($request));
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }

    #[Route('/login/passkey', name: 'app_login_passkey', methods: ['POST'])]
    public function passkeyLogin(): never
    {
        throw new \LogicException('Handled by PasskeyAuthenticator.');
    }

    #[Route('/logout', name: 'app_logout')]
    public function logout(): never
    {
        throw new \LogicException('Handled by the firewall.');
    }
}
