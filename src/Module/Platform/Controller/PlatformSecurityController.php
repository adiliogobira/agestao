<?php

namespace App\Module\Platform\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

class PlatformSecurityController extends AbstractController
{
    #[Route('/platform/login', name: 'platform_login')]
    public function login(AuthenticationUtils $authenticationUtils): Response
    {
        if ($this->getUser()) {
            return $this->redirectToRoute('platform_billing_index');
        }

        // dd('platform/security/login.html.twig', [
        //     'last_username' => $authenticationUtils->getLastUsername(),
        //     'error' => $authenticationUtils->getLastAuthenticationError(),
        // ]);

        return $this->render('platform/security/login.html.twig', [
            'last_username' => $authenticationUtils->getLastUsername(),
            'error' => $authenticationUtils->getLastAuthenticationError(),
        ]);
    }

    #[Route('/platform/logout', name: 'platform_logout')]
    public function logout(): void
    {
        throw new \LogicException('Esta rota é interceptada pelo firewall.');
    }
}