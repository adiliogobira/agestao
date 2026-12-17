<?php
declare(strict_types=1);

namespace App\Module\Fiscal\Nfe\Service;

use App\Module\Establishment\Entity\EstablishmentSetting;
use App\Module\Fiscal\Certificado\CertificateVault;
use Doctrine\ORM\EntityManagerInterface;
use NFePHP\NFe\Tools;

/**
 * Monta o Tools do sped-nfe para um estabelecimento: config a partir dos dados do emitente,
 * CSC decifrado e certificado A1 decifrado. Tudo existe só durante a operação.
 */
final class SpedToolsFactory
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly CertificateVault $vault,
    ) {}

    public function criar(int $tenant, int $ambiente): Tools
    {
        $emitente = $this->em->find(EstablishmentSetting::class, $tenant)
            ?? throw new \DomainException('Configure os dados do emitente antes de emitir.');

        $config = [
            'atualizacao' => date('Y-m-d H:i:s'),
            'tpAmb'       => $ambiente,
            'razaosocial' => (string) $emitente->getRazaoSocial(),
            'cnpj'        => (string) preg_replace('/\D/', '', (string) $emitente->getCnpj()),
            'siglaUF'     => (string) $emitente->getUf(),
            'schemes'     => 'PL_009_V4',
            'versao'      => '4.00',
        ];

        $csc = $this->vault->csc($tenant);
        if ($csc !== null) {
            $config['CSC'] = $csc['token'];
            $config['CSCid'] = $csc['id'];
        }

        return new Tools(json_encode($config, JSON_THROW_ON_ERROR), $this->vault->abrir($tenant));
    }
}
