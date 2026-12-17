<?php
declare(strict_types=1);

namespace App\Module\Platform\Controller;

use App\Module\Security\Entity\User;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Renovação para quem está com o login bloqueado por assinatura vencida.
 * O acesso é comprovado pelo e-mail e senha, sem abrir sessão de login: só libera a tela de assinatura.
 */
final class RenovacaoController extends AbstractController
{
    #[Route('/renovar', name: 'renovar_index', methods: ['GET'])]
    public function index(): Response
    {
        if ($this->getUser() !== null) {
            return $this->redirectToRoute('assinatura_index');
        }

        return $this->render('renovar/index.html.twig');
    }

    #[Route('/renovar', name: 'renovar_entrar', methods: ['POST'])]
    public function entrar(Request $request, Connection $db, EntityManagerInterface $em, UserPasswordHasherInterface $hasher): Response
    {
        if (!$this->isCsrfTokenValid('renovar_form', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }

        $email = mb_strtolower(trim((string) $request->request->get('email', '')));
        $senha = (string) $request->request->get('senha', '');

        $usuario = $email !== '' ? $em->getRepository(User::class)->findOneBy(['email' => $email]) : null;
        if (!$usuario instanceof User || !$hasher->isPasswordValid($usuario, $senha)) {
            $this->addFlash('danger', 'E-mail ou senha incorretos.');

            return $this->redirectToRoute('renovar_index');
        }

        $status = $db->fetchOne('SELECT status_acesso FROM estabelecimento WHERE id = ?', [$usuario->getEstabelecimentoId()]);
        if ($status === 'ACTIVE') {
            $this->addFlash('info', 'Sua assinatura já está ativa. Entre normalmente na plataforma.');

            return $this->redirectToRoute('app_login');
        }

        $sessao = $request->getSession();
        $sessao->set('assinatura_tenant', $usuario->getEstabelecimentoId());
        $sessao->set('assinatura_email', $usuario->getUserIdentifier());

        return $this->redirectToRoute('assinatura_index');
    }
}
