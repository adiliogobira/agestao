<?php

declare(strict_types=1);

namespace App\Module\Security\Checker;

use App\Module\Security\Entity\User;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

final class EstablishmentUserChecker implements UserCheckerInterface
{
    public function __construct(private readonly \Doctrine\DBAL\Connection $db) {}

    public function checkPreAuth(UserInterface $user): void
    {
        if (!$user instanceof User) {
            return;
        }

        if ($user->getStatusUsuario() === 'PENDING_ACTIVATION') {
            throw new CustomUserMessageAccountStatusException(
                'Sua conta ainda não foi ativada. Solicite ao administrador do estabelecimento o link de ativação.'
            );
        }

        if ($user->getStatusUsuario() !== 'ACTIVE') {
            throw new CustomUserMessageAccountStatusException(
                'Seu usuário está desativado. Entre em contato com o administrador do estabelecimento.'
            );
        }

        if (!$user->isAtivo()) {
            throw new CustomUserMessageAccountStatusException(
                'O acesso do estabelecimento está pendente de regularização financeira.'
            );
        }

        $status = $this->db->fetchOne('SELECT status_acesso FROM estabelecimento WHERE id = ?', [$user->getEstabelecimentoId()]);
        // Só bloqueia assinatura suspensa por vencimento. PENDING_PAYMENT segue o controle antigo (usuario.ativo),
        // para não barrar estabelecimentos já existentes que nunca passaram pela cobrança recorrente.
        if ($status === 'SUSPENDED') {
            throw new CustomUserMessageAccountStatusException(
                'Acesso inativo: a assinatura está vencida ou aguardando pagamento. Renove em /renovar.'
            );
        }
    }

    public function checkPostAuth(UserInterface $user): void
    {
    }
}
