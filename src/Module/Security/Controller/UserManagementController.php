<?php

declare(strict_types=1);

namespace App\Module\Security\Controller;

use App\Module\Platform\Billing\Gate\PlanoGate;

use App\Module\Security\Entity\User;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
#[Route('/usuarios')]
final class UserManagementController extends AbstractController
{
    private const ALLOWED_ROLES = ['ROLE_USER', 'ROLE_CASHIER', 'ROLE_MANAGER', 'ROLE_ADMIN'];
    private const ROLE_LABELS = [
        'ROLE_ADMIN' => 'Administrador',
        'ROLE_MANAGER' => 'Gerente',
        'ROLE_CASHIER' => 'Operador de caixa',
        'ROLE_USER' => 'Usuário',
    ];

    #[Route('', name: 'user_index', methods: ['GET'])]
    public function index(Connection $db): Response
    {
        $tenantId = $this->tenantId();
        $items = $db->fetchAllAssociative(
            'SELECT id, nome, email, roles, status_usuario, ativo, ativado_em
             FROM usuario WHERE estabelecimento_id = ? ORDER BY nome ASC',
            [$tenantId]
        );

        foreach ($items as &$item) {
            $roles = json_decode((string) $item['roles'], true) ?: ['ROLE_USER'];
            $item['perfil'] = self::ROLE_LABELS[$this->primaryRole($roles)] ?? 'Usuário';
            $item['status_usuario'] = $item['status_usuario'] ?: 'ACTIVE';
        }
        unset($item);

        return $this->render('users/index.html.twig', ['items' => $items]);
    }

    #[Route('/novo', name: 'user_new', methods: ['GET', 'POST'])]
    public function new(Request $request, Connection $db, UserPasswordHasherInterface $hasher, PlanoGate $gate): Response
    {
        $data = ['nome' => '', 'email' => '', 'role' => 'ROLE_USER'];
        $errors = [];
        $activationUrl = null;

        if ($request->isMethod('POST')) {
            $data = $request->request->all();
            if (!$this->isCsrfTokenValid('user_new', (string) $request->request->get('_token'))) {
                throw $this->createAccessDeniedException('Formulário expirado. Atualize a página.');
            }

            $tenantUsuarios = $this->getUser()->getEstabelecimentoId();
            $limite = $gate->limiteUsuarios($tenantUsuarios);
            if ($limite !== null && (int) $db->fetchOne('SELECT COUNT(*) FROM usuario WHERE estabelecimento_id = ?', [$tenantUsuarios]) >= $limite) {
                $this->addFlash('danger', 'Seu plano permite até '.$limite.' usuário(s). Faça upgrade para adicionar mais.');
                return $this->redirectToRoute('user_index');
            }

            $nome = trim((string) ($data['nome'] ?? ''));
            $email = mb_strtolower(trim((string) ($data['email'] ?? '')));
            $role = (string) ($data['role'] ?? 'ROLE_USER');

            if ($nome === '' || mb_strlen($nome) > 120) $errors['nome'] = 'Informe o nome (até 120 caracteres).';
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 180) $errors['email'] = 'Informe um e-mail válido.';
            if (!in_array($role, self::ALLOWED_ROLES, true)) $errors['role'] = 'Selecione um perfil válido.';
            if (!$errors && $db->fetchOne('SELECT id FROM usuario WHERE email = ?', [$email])) $errors['email'] = 'Este e-mail já está cadastrado no AG Gestão.';

            if (!$errors) {
                $token = $this->newToken();
                $tenantId = $this->tenantId();
                $establishmentActive = (bool) $db->fetchOne("SELECT 1 FROM estabelecimento WHERE id = ? AND status_acesso = 'ACTIVE'", [$tenantId]);
                $user = new User($email, $nome, $tenantId);
                // A senha aleatória nunca é apresentada. O colaborador a substitui no fluxo de ativação.
                $user->setPassword($hasher->hashPassword($user, bin2hex(random_bytes(48))));

                try {
                    $db->insert('usuario', [
                        'estabelecimento_id' => $tenantId,
                        'email' => $email,
                        'password' => $user->getPassword(),
                        'roles' => json_encode([$role], JSON_THROW_ON_ERROR),
                        'nome' => $nome,
                        'ativo' => $establishmentActive ? 1 : 0,
                        'status_usuario' => 'PENDING_ACTIVATION',
                        'activation_token_hash' => hash('sha256', $token),
                        'activation_expires_at' => (new \DateTimeImmutable('+48 hours'))->format('Y-m-d H:i:s'),
                        'ativado_em' => null,
                    ]);
                } catch (UniqueConstraintViolationException) {
                    $errors['email'] = 'Este e-mail já está cadastrado no AG Gestão.';
                }

                if (!$errors) {
                    $activationUrl = $this->generateUrl('user_activate', ['token' => $token]);
                    $activationUrl = $request->getSchemeAndHttpHost() . $activationUrl;
                    return $this->render('users/invitation.html.twig', [
                        'activationUrl' => $activationUrl,
                        'email' => $email,
                        'expiresAt' => new \DateTimeImmutable('+48 hours'),
                    ]);
                }
            }
        }

        return $this->render('users/form.html.twig', [
            'mode' => 'new', 'item' => $data, 'errors' => $errors,
            'roles' => self::ROLE_LABELS,
            'activationUrl' => null,
        ]);
    }

    #[Route('/{id}/editar', name: 'user_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(int $id, Request $request, Connection $db): Response
    {
        $item = $this->findTenantUser($db, $id);
        $errors = [];
        $activationUrl = null;
        $currentUserId = (int) $this->getUser()->getId();

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('user_edit_'.$id, (string) $request->request->get('_token'))) {
                throw $this->createAccessDeniedException('Formulário expirado. Atualize a página.');
            }

            if ($request->request->get('action') === 'generate_invitation') {
                if ($item['status_usuario'] !== 'PENDING_ACTIVATION') {
                    throw $this->createAccessDeniedException('Somente contas pendentes podem receber novo link.');
                }
                $token = $this->newToken();
                $db->update('usuario', [
                    'activation_token_hash' => hash('sha256', $token),
                    'activation_expires_at' => (new \DateTimeImmutable('+48 hours'))->format('Y-m-d H:i:s'),
                ], ['id' => $id, 'estabelecimento_id' => $this->tenantId()]);
                $activationUrl = $request->getSchemeAndHttpHost() . $this->generateUrl('user_activate', ['token' => $token]);
            } else {
                $nome = trim((string) $request->request->get('nome'));
                $email = mb_strtolower(trim((string) $request->request->get('email')));
                $role = (string) $request->request->get('role');
                $status = (string) $request->request->get('status_usuario');

                if ($nome === '' || mb_strlen($nome) > 120) $errors['nome'] = 'Informe o nome (até 120 caracteres).';
                if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 180) $errors['email'] = 'Informe um e-mail válido.';
                if (!in_array($role, self::ALLOWED_ROLES, true)) $errors['role'] = 'Selecione um perfil válido.';
                if (!in_array($status, ['ACTIVE', 'INACTIVE', 'PENDING_ACTIVATION'], true)) $errors['status_usuario'] = 'Status inválido.';
                if ($item['status_usuario'] === 'PENDING_ACTIVATION' && $status !== 'PENDING_ACTIVATION') $errors['status_usuario'] = 'Esta conta precisa concluir a ativação pelo link antes de ser liberada ou desativada.';
                if ($item['status_usuario'] !== 'PENDING_ACTIVATION' && $status === 'PENDING_ACTIVATION') $errors['status_usuario'] = 'Não é possível retornar uma conta ativada para pendente.';
                if ($id === $currentUserId && ($status !== 'ACTIVE' || $role !== 'ROLE_ADMIN')) $errors['status_usuario'] = 'Você não pode desativar ou remover seu próprio perfil de administrador.';
                $currentRoles = json_decode((string) $item['roles'], true) ?: [];
                if (!$errors && in_array('ROLE_ADMIN', $currentRoles, true) && ($role !== 'ROLE_ADMIN' || $status !== 'ACTIVE')) {
                    $activeAdmins = (int) $db->fetchOne(
                        "SELECT COUNT(*) FROM usuario WHERE estabelecimento_id = ? AND status_usuario = 'ACTIVE' AND JSON_CONTAINS(roles, JSON_QUOTE('ROLE_ADMIN'))",
                        [$this->tenantId()]
                    );
                    if ($activeAdmins <= 1) $errors['status_usuario'] = 'O estabelecimento precisa manter pelo menos um administrador ativo.';
                }
                if (!$errors && $db->fetchOne('SELECT id FROM usuario WHERE email = ? AND id <> ?', [$email, $id])) $errors['email'] = 'Este e-mail já está em uso.';

                if (!$errors) {
                    if ($status !== 'PENDING_ACTIVATION') {
                        $db->update('usuario', [
                            'nome' => $nome,
                            'email' => $email,
                            'roles' => json_encode([$role], JSON_THROW_ON_ERROR),
                            'status_usuario' => $status,
                            'activation_token_hash' => null,
                            'activation_expires_at' => null,
                        ], ['id' => $id, 'estabelecimento_id' => $this->tenantId()]);
                    } else {
                        $db->update('usuario', [
                            'nome' => $nome,
                            'email' => $email,
                            'roles' => json_encode([$role], JSON_THROW_ON_ERROR),
                        ], ['id' => $id, 'estabelecimento_id' => $this->tenantId()]);
                    }
                    $this->addFlash('success', 'Usuário atualizado com sucesso.');
                    return $this->redirectToRoute('user_index');
                }
                $item = array_merge($item, ['nome' => $nome, 'email' => $email, 'roles' => json_encode([$role]), 'status_usuario' => $status]);
            }
        }

        $roles = json_decode((string) $item['roles'], true) ?: ['ROLE_USER'];
        return $this->render('users/form.html.twig', [
            'mode' => 'edit', 'item' => $item, 'errors' => $errors,
            'roles' => self::ROLE_LABELS, 'selectedRole' => $this->primaryRole($roles),
            'activationUrl' => $activationUrl,
        ]);
    }

    private function tenantId(): int
    {
        $user = $this->getUser();
        if (!$user instanceof User) throw $this->createAccessDeniedException();
        return $user->getEstabelecimentoId();
    }

    private function findTenantUser(Connection $db, int $id): array
    {
        $item = $db->fetchAssociative(
            'SELECT id, nome, email, roles, status_usuario, ativo, ativado_em
             FROM usuario WHERE id = ? AND estabelecimento_id = ?',
            [$id, $this->tenantId()]
        );
        if (!$item) throw $this->createNotFoundException('Usuário não encontrado neste estabelecimento.');
        $item['status_usuario'] = $item['status_usuario'] ?: 'ACTIVE';
        return $item;
    }

    private function newToken(): string
    {
        return bin2hex(random_bytes(32));
    }

    private function primaryRole(array $roles): string
    {
        foreach (['ROLE_ADMIN', 'ROLE_MANAGER', 'ROLE_CASHIER', 'ROLE_USER'] as $role) {
            if (in_array($role, $roles, true)) return $role;
        }
        return 'ROLE_USER';
    }
}
