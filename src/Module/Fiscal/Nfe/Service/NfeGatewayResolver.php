<?php
declare(strict_types=1);

namespace App\Module\Fiscal\Nfe\Service;

use App\Module\Fiscal\Nfe\Contract\NfeGatewayInterface;
use App\Module\Fiscal\Nfe\Gateway\HttpNfeGateway;
use App\Module\Fiscal\Nfe\Gateway\SpedNfeGateway;
use App\Module\Fiscal\Nfe\Gateway\SimulacaoGateway;

/** Escolhe o driver de emissão pela configuração NFE_DRIVER (simulacao, sped ou http). */
final class NfeGatewayResolver
{
    public function __construct(
        private readonly SimulacaoGateway $simulacao,
        private readonly HttpNfeGateway $http,
        private readonly SpedNfeGateway $sped,
        private readonly string $driver,
    ) {}

    public function atual(): NfeGatewayInterface
    {
        return match ($this->driver) {
            'simulacao' => $this->simulacao,
            'http'      => $this->http,
            'sped'      => $this->sped,
            default     => throw new \InvalidArgumentException(sprintf('NFE_DRIVER inválido: "%s". Use "simulacao", "sped" ou "http".', $this->driver)),
        };
    }
}
