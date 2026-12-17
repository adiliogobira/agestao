<?php
declare(strict_types=1);

namespace App\Module\Platform\Billing\Gate;

use App\Module\Security\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/** plano_permite('codigo'): usado no menu para esconder o que o plano não inclui. */
final class PlanoTwigExtension extends AbstractExtension
{
    public function __construct(private readonly Security $security, private readonly PlanoGate $gate) {}

    public function getFunctions(): array
    {
        return [new TwigFunction('plano_permite', function (string $codigo): bool {
            $usuario = $this->security->getUser();

            return $usuario instanceof User && $this->gate->permite($usuario->getEstabelecimentoId(), $codigo);
        })];
    }
}
