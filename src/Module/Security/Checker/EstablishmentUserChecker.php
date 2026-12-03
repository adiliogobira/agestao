<?php

declare(strict_types=1);

namespace App\Module\Security\Checker;

use App\Module\Security\Entity\User;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

final class EstablishmentUserChecker implements UserCheckerInterface
{
    public function checkPreAuth(UserInterface $user): void
    {
        if ($user instanceof User && !$user->isAtivo()) {
            throw new CustomUserMessageAccountStatusException(
                'Seu acesso está pendente. A liberação acontece após a confirmação do pagamento da primeira fatura.'
            );
        }
    }

    public function checkPostAuth(UserInterface $user): void
    {
    }
}
