<?php
declare(strict_types=1);

namespace App\Module\ConsumoInterno\Twig;

use App\Module\ConsumoInterno\Service\ConsumoConfig;
use App\Module\Security\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/** consumo_habilitado(): mostra o menu do consumo interno apenas quando o estabelecimento habilitou. */
final class ConsumoTwigExtension extends AbstractExtension
{
    public function __construct(private readonly Security $security, private readonly ConsumoConfig $config) {}

    public function getFunctions(): array
    {
        return [new TwigFunction('consumo_habilitado', function (): bool {
            $usuario = $this->security->getUser();

            return $usuario instanceof User && $this->config->habilitado($usuario->getEstabelecimentoId());
        })];
    }
}
