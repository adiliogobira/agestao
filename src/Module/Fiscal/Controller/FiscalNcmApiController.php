<?php
declare(strict_types=1);

namespace App\Module\Fiscal\Controller;

use App\Module\Fiscal\Entity\FiscalNcm;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Consulta de NCM ativo do estabelecimento, usada pelo formulário de produto para preencher alíquotas. */
#[IsGranted('ROLE_USER')]
#[\App\Module\Platform\Billing\Gate\PlanoRecurso('ncm')]
final class FiscalNcmApiController extends AbstractController
{
    #[Route('/api/fiscal/ncm/{codigo}', name: 'api_fiscal_ncm', requirements: ['codigo' => '\d{8}'], methods: ['GET'])]
    public function show(string $codigo, EntityManagerInterface $em): JsonResponse
    {
        $ncm = $em->getRepository(FiscalNcm::class)->findOneBy([
            'estabelecimentoId' => $this->getUser()->getEstabelecimentoId(),
            'codigo'            => $codigo,
            'ativo'             => true,
        ]);

        if ($ncm === null) {
            return $this->json(['encontrado' => false], 404);
        }

        return $this->json([
            'encontrado'    => true,
            'codigo'        => $ncm->getCodigo(),
            'descricao'     => $ncm->getDescricao(),
            'cest'          => $ncm->getCest(),
            'cfop_padrao'   => $ncm->getCfopPadrao(),
            'situacao_icms' => $ncm->getSituacaoIcms(),
            'aliquota_icms' => $ncm->getAliquotaIcms(),
            'cst_ipi'       => $ncm->getCstIpi(),
            'aliquota_ipi'  => $ncm->getAliquotaIpi(),
            'cst_pis'       => $ncm->getCstPis(),
            'aliquota_pis'  => $ncm->getAliquotaPis(),
            'cst_cofins'    => $ncm->getCstCofins(),
            'aliquota_cofins' => $ncm->getAliquotaCofins(),
        ]);
    }
}
