<?php
namespace App\Module\Security\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

final class SecurityController extends AbstractController
{
    #[Route('/login', name: 'app_login')]
    public function login(AuthenticationUtils $auth): Response
    {
        return $this->render('security/login.html.twig', ['last_username'=>$auth->getLastUsername(), 'error'=>$auth->getLastAuthenticationError()]);
    }
    #[Route('/logout', name: 'app_logout')]
    public function logout(): void { throw new \LogicException('Interceptado pelo firewall.'); }
}
