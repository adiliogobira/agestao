<?php
declare(strict_types=1);

namespace App\Module\Fiscal\Controller;

use App\Module\Establishment\Entity\EstablishmentSetting;
use App\Module\Platform\Billing\Gate\PlanoGate;

use App\Module\Fiscal\Entity\FiscalDocument;
use App\Module\Fiscal\Nfe\Dto\NfeStatus;
use App\Module\Fiscal\Nfe\Exception\NfeValidationException;
use App\Module\Fiscal\Nfe\Service\NfeEmissionService;
use App\Module\Sales\Entity\Sale;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
#[Route('/fiscal/notas')]
final class NfeController extends AbstractController
{
    #[Route('', name: 'fiscal_notas_index', methods: ['GET'])]
    public function index(EntityManagerInterface $em, NfeEmissionService $servico, PlanoGate $gate): Response
    {
        $tenant = $this->getUser()->getEstabelecimentoId();
        $vendas = $em->getRepository(Sale::class)->findBy(
            ['estabelecimentoId' => $tenant, 'status' => 'CONCLUIDA', 'tipoOperacao' => 'VENDA'],
            ['criadaEm' => 'DESC'],
            50
        );
        $notas = $em->getRepository(FiscalDocument::class)->findBy(
            ['estabelecimentoId' => $tenant],
            ['id' => 'DESC'],
            100
        );

        // Última nota de cada venda (a lista já vem do mais recente ao mais antigo).
        $ultimaPorVenda = [];
        foreach ($notas as $nota) {
            $ultimaPorVenda[$nota->getVendaId()] ??= $nota;
        }

        $emitente = $em->find(EstablishmentSetting::class, $tenant);

        return $this->render('fiscal/notas/index.html.twig', [
            'pendentes'      => $servico->contarPendentes($tenant),
            'emitirPdv'      => (bool) $emitente?->isEmitirNfePdv(),
            'modeloPdv'      => $emitente?->getModeloNotaPdv() ?? 65,
            'vendas'         => $vendas,
            'notas'          => $notas,
            'ultimaPorVenda' => $ultimaPorVenda,
            'ambiente'       => $this->getParameter('nfe_ambiente'),
            'driver'         => $this->getParameter('nfe_driver'),
        ]);
    }

    #[Route('/emitir-pendentes', name: 'fiscal_notas_emitir_pendentes', methods: ['POST'])]
    public function emitirPendentes(Request $request, NfeEmissionService $servico, PlanoGate $gate): Response
    {
        $tenant = $this->getUser()->getEstabelecimentoId();
        if (!$this->isCsrfTokenValid('fiscal_emitir_pendentes', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }

        $modelo = $request->request->getInt('modelo', 65) === 55 ? 55 : 65;
        $permite = static fn (int $m): bool => $gate->permite($tenant, $m === 55 ? 'nfe' : 'nfce');
        if (!$permite($modelo)) {
            $this->addFlash('danger', 'Seu plano não inclui emissão de '.($modelo === 55 ? 'NF-e' : 'NFC-e').'.');

            return $this->redirectToRoute('fiscal_notas_index');
        }

        $resultado = $servico->emitirPendentes($tenant, $modelo, 50, $permite);
        $this->addFlash($resultado['emitidas'] > 0 ? 'success' : 'warning', sprintf(
            '%d de %d venda(s) com nota emitida.', $resultado['emitidas'], $resultado['processadas']
        ));
        foreach (array_slice($resultado['erros'], 0, 5) as $erro) {
            $this->addFlash('danger', $erro);
        }
        if ($resultado['restantes'] > 0) {
            $this->addFlash('info', sprintf('Ainda restam %d venda(s) sem nota. Clique de novo para continuar.', $resultado['restantes']));
        }

        return $this->redirectToRoute('fiscal_notas_index');
    }

    #[Route('/venda/{id}/emitir/{modelo}', name: 'fiscal_nota_emitir', methods: ['POST'], requirements: ['id' => '\d+', 'modelo' => '55|65'])]
    public function emitir(Sale $sale, int $modelo, Request $request, NfeEmissionService $servico, PlanoGate $gate): Response
    {
        $tenant = $this->getUser()->getEstabelecimentoId();
        if ($sale->getEstabelecimentoId() !== $tenant) {
            throw $this->createNotFoundException();
        }
        if (!$this->isCsrfTokenValid('fiscal_emitir_'.$sale->getId().'_'.$modelo, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
        if (!$gate->permite($tenant, $modelo === 55 ? 'nfe' : 'nfce')) {
            $this->addFlash('danger', 'Seu plano não inclui emissão de '.($modelo === 55 ? 'NF-e' : 'NFC-e').'.');

            return $this->redirectToRoute('fiscal_notas_index');
        }

        try {
            $doc = $servico->emitir($sale, $tenant, $modelo);
            $this->addFlash(
                match ($doc->getStatus()) {
                    NfeStatus::AUTORIZADA->value => 'success',
                    NfeStatus::SIMULADA->value => 'info',
                    default => 'warning',
                },
                sprintf('%s nº %d: %s. %s', $modelo === 65 ? 'NFC-e' : 'NF-e', $doc->getNumero(), $this->rotulo($doc->getStatus()), $doc->getMensagem() ?? '')
            );
        } catch (NfeValidationException $e) {
            $this->addFlash('danger', $e->getMessage().' '.implode(' ', array_values($e->errors)));
        } catch (\DomainException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirectToRoute('fiscal_notas_index');
    }

    #[Route('/{id}/consultar', name: 'fiscal_nota_consultar', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function consultar(FiscalDocument $nota, Request $request, NfeEmissionService $servico): Response
    {
        $this->garantirTenant($nota);
        if (!$this->isCsrfTokenValid('fiscal_consultar_'.$nota->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }

        try {
            $servico->consultar($nota);
            $this->addFlash('info', 'Nota nº '.$nota->getNumero().': '.$this->rotulo($nota->getStatus()).'. '.($nota->getMensagem() ?? ''));
        } catch (\DomainException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirectToRoute('fiscal_notas_index');
    }

    #[Route('/{id}/cancelar', name: 'fiscal_nota_cancelar', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function cancelar(FiscalDocument $nota, Request $request, NfeEmissionService $servico): Response
    {
        $this->garantirTenant($nota);
        if (!$this->isCsrfTokenValid('fiscal_cancelar_'.$nota->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }

        try {
            $servico->cancelar($nota, (string) $request->request->get('justificativa', ''));
            $this->addFlash($nota->getStatus() === NfeStatus::CANCELADA->value ? 'success' : 'warning',
                'Nota nº '.$nota->getNumero().': '.$this->rotulo($nota->getStatus()).'. '.($nota->getMensagem() ?? ''));
        } catch (\DomainException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirectToRoute('fiscal_notas_index');
    }

    #[Route('/{id}/xml', name: 'fiscal_nota_xml', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function xml(FiscalDocument $nota, NfeEmissionService $servico): Response
    {
        $this->garantirTenant($nota);
        $conteudo = $servico->lerXml($nota);
        if ($conteudo === null) {
            throw $this->createNotFoundException('XML não disponível para esta nota.');
        }

        $nomeArquivo = ($nota->getChave() ?? 'nota-'.$nota->getNumero()).'.xml';

        return new Response($conteudo, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$nomeArquivo.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function garantirTenant(FiscalDocument $nota): void
    {
        if ($nota->getEstabelecimentoId() !== $this->getUser()->getEstabelecimentoId()) {
            throw $this->createNotFoundException();
        }
    }

    private function rotulo(string $status): string
    {
        return match ($status) {
            'AUTORIZADA' => 'autorizada',
            'REJEITADA' => 'rejeitada',
            'CANCELADA' => 'cancelada',
            'EM_PROCESSAMENTO' => 'em processamento',
            'SIMULADA' => 'simulada (não enviada à SEFAZ)',
            'ERRO' => 'erro',
            default => mb_strtolower($status),
        };
    }
}
