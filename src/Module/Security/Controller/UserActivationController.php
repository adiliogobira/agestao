<?php

declare(strict_types=1);

namespace App\Module\Security\Controller;

use App\Module\Security\Entity\User;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;

final class UserActivationController extends AbstractController
{
    #[Route('/ativar-conta/{token}', name: 'user_activate', requirements: ['token' => '[a-f0-9]{64}'], methods: ['GET', 'POST'])]
    public function activate(string $token, Request $request, Connection $db, UserPasswordHasherInterface $hasher): Response
    {
        $row = $db->fetchAssociative(
            'SELECT id, email, nome, estabelecimento_id, status_usuario
             FROM usuario WHERE activation_token_hash = ? AND activation_expires_at > NOW()',
            [hash('sha256', $token)]
        );

        if (!$row || $row['status_usuario'] !== 'PENDING_ACTIVATION') {
            return $this->render('users/activation_invalid.html.twig', status: Response::HTTP_GONE);
        }

        $errors = [];
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('activate_user_'.$token, (string) $request->request->get('_token'))) {
                $errors['geral'] = 'Sua sessão expirou. Atualize a página e tente novamente.';
            }
            $password = (string) $request->request->get('password');
            $confirmation = (string) $request->request->get('password_confirmation');
            if (strlen($password) < 12) $errors['password'] = 'A senha deve possuir pelo menos 12 caracteres.';
            if ($password !== $confirmation) $errors['password_confirmation'] = 'As senhas informadas não conferem.';

            if (!$errors) {
                $user = new User((string) $row['email'], (string) $row['nome'], (int) $row['estabelecimento_id']);
                $hashedPassword = $hasher->hashPassword($user, $password);
                $updated = $db->executeStatement(
                    "UPDATE usuario SET password = ?, status_usuario = 'ACTIVE', ativado_em = NOW(), activation_token_hash = NULL, activation_expires_at = NULL
                     WHERE id = ? AND status_usuario = 'PENDING_ACTIVATION' AND activation_token_hash = ? AND activation_expires_at > NOW()",
                    [$hashedPassword, (int) $row['id'], hash('sha256', $token)]
                );
                if ($updated !== 1) {
                    return $this->render('users/activation_invalid.html.twig', status: Response::HTTP_GONE);
                }
                return $this->render('users/activation_success.html.twig', ['email' => $row['email']]);
            }
        }

        return $this->render('users/activate.html.twig', ['item' => $row, 'errors' => $errors, 'token' => $token]);
    }
}
