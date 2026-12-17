<?php
declare(strict_types=1);

namespace App\Module\Fiscal\Controller;

use App\Module\Fiscal\Entity\FiscalNcm;
use App\Module\Fiscal\Service\TributacaoRules;
use App\Module\Shared\Http\AjaxResponder;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Tabela de NCM e alíquotas padrão do estabelecimento. */
#[IsGranted('ROLE_USER')]
#[Route('/fiscal/ncm')]
#[\App\Module\Platform\Billing\Gate\PlanoRecurso('ncm')]
final class FiscalNcmController extends AbstractController
{
    private const CSRF_EXPIRADO = 'Sua sessão de formulário expirou. Recarregue a página e tente novamente.';
    private const CSRF_FORM = 'fiscal_ncm_form';

    #[Route('', name: 'fiscal_ncm_index', methods: ['GET'])]
    public function index(EntityManagerInterface $em): Response
    {
        $items = $em->getRepository(FiscalNcm::class)->findBy(
            ['estabelecimentoId' => $this->getUser()->getEstabelecimentoId()],
            ['codigo' => 'ASC']
        );

        return $this->render('fiscal/ncm/index.html.twig', ['items' => $items]);
    }

    #[Route('/novo', name: 'fiscal_ncm_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $em): Response
    {
        return $this->handleForm($request, $em, new FiscalNcm(), $this->generateUrl('fiscal_ncm_new'), false);
    }

    #[Route('/{id}/editar', name: 'fiscal_ncm_edit', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
    public function edit(FiscalNcm $item, Request $request, EntityManagerInterface $em): Response
    {
        if ($item->getEstabelecimentoId() !== $this->getUser()->getEstabelecimentoId()) {
            throw $this->createNotFoundException();
        }

        return $this->handleForm($request, $em, $item, $this->generateUrl('fiscal_ncm_edit', ['id' => $item->getId()]), true);
    }

    private function handleForm(Request $request, EntityManagerInterface $em, FiscalNcm $item, string $action, bool $editing): Response
    {
        $tenant = $this->getUser()->getEstabelecimentoId();
        $error = null;
        $errors = [];
        $values = $this->valuesFrom($item);

        if ($request->isMethod('POST')) {
            $ajax = AjaxResponder::isAjax($request);
            if (!$this->isCsrfTokenValid(self::CSRF_FORM, (string) $request->request->get('_token'))) {
                if ($ajax) return AjaxResponder::error(self::CSRF_EXPIRADO, 403);
                throw $this->createAccessDeniedException();
            }

            $values = $this->readInput($request);
            $errors = $this->validate($values, $em, $item, $tenant);

            if ($errors === []) {
                $this->apply($item, $values, $tenant);
                try {
                    $em->persist($item);
                    $em->flush();
                } catch (UniqueConstraintViolationException) {
                    $errors = ['codigo' => 'Este NCM já está cadastrado neste estabelecimento.'];
                }
            }

            if ($errors === []) {
                $message = $editing ? 'NCM atualizado com sucesso.' : 'NCM cadastrado com sucesso.';
                if ($ajax) {
                    return AjaxResponder::success($message, ['redirect' => $this->generateUrl('fiscal_ncm_index')]);
                }
                return $this->redirectToRoute('fiscal_ncm_index');
            }

            if ($ajax) return AjaxResponder::error('Revise os campos destacados.', 422, $errors);
            $error = 'Revise os campos destacados.';
        }

        return $this->render('fiscal/ncm/form.html.twig', [
            'values'       => $values,
            'errors'       => $errors,
            'error'        => $error,
            'editing'      => $editing,
            'action'       => $action,
            'situacoes'    => TributacaoRules::situacoesAgrupadas(),
            'cstIpi'       => TributacaoRules::CST_IPI,
            'cstPisCofins' => TributacaoRules::CST_PIS_COFINS,
        ]);
    }

    private function valuesFrom(FiscalNcm $n): array
    {
        return [
            'codigo'        => $n->getCodigo(),
            'descricao'     => $n->getDescricao(),
            'cest'          => $n->getCest() ?? '',
            'cfop_padrao'   => $n->getCfopPadrao() ?? '',
            'situacao_icms' => $n->getSituacaoIcms(),
            'aliquota_icms' => $this->decimal($n->getAliquotaIcms()),
            'cst_ipi'       => $n->getCstIpi() ?? '',
            'aliquota_ipi'  => $this->decimal($n->getAliquotaIpi()),
            'cst_pis'       => $n->getCstPis() ?? '',
            'aliquota_pis'  => $this->decimal($n->getAliquotaPis()),
            'cst_cofins'    => $n->getCstCofins() ?? '',
            'aliquota_cofins' => $this->decimal($n->getAliquotaCofins()),
            'ativo'         => $n->isAtivo(),
        ];
    }

    private function decimal(string $v): string
    {
        if (!str_contains($v, '.')) {
            return $v;
        }
        return rtrim(rtrim($v, '0'), '.') ?: '0';
    }

    private function readInput(Request $request): array
    {
        $r = $request->request;
        $text = static fn (string $k): string => trim((string) $r->get($k, ''));
        $digits = static fn (string $k): string => preg_replace('/\D+/', '', (string) $r->get($k, '')) ?? '';
        $decimal = static fn (string $k): string => str_replace(',', '.', trim((string) $r->get($k, ''))) ?: '0';

        return [
            'codigo'          => $digits('codigo'),
            'descricao'       => preg_replace('/\s+/', ' ', $text('descricao')) ?? '',
            'cest'            => $digits('cest'),
            'cfop_padrao'     => $digits('cfop_padrao'),
            'situacao_icms'   => $text('situacao_icms'),
            'aliquota_icms'   => $decimal('aliquota_icms'),
            'cst_ipi'         => $text('cst_ipi'),
            'aliquota_ipi'    => $decimal('aliquota_ipi'),
            'cst_pis'         => $text('cst_pis'),
            'aliquota_pis'    => $decimal('aliquota_pis'),
            'cst_cofins'      => $text('cst_cofins'),
            'aliquota_cofins' => $decimal('aliquota_cofins'),
            'ativo'           => $r->getBoolean('ativo'),
        ];
    }

    private function validate(array $v, EntityManagerInterface $em, FiscalNcm $item, int $tenant): array
    {
        $e = [];

        if (!TributacaoRules::ncmValido($v['codigo'])) {
            $e['codigo'] = 'O NCM deve ter 8 dígitos.';
        } else {
            $existente = $em->getRepository(FiscalNcm::class)->findOneBy(['estabelecimentoId' => $tenant, 'codigo' => $v['codigo']]);
            if ($existente !== null && $existente !== $item) {
                $e['codigo'] = 'Este NCM já está cadastrado neste estabelecimento.';
            }
        }
        if ($v['descricao'] === '' || mb_strlen($v['descricao']) > 255) {
            $e['descricao'] = 'Informe a descrição (até 255 caracteres).';
        }
        if ($v['cest'] !== '' && !TributacaoRules::cestValido($v['cest'])) {
            $e['cest'] = 'O CEST deve ter 7 dígitos.';
        }
        if ($v['cfop_padrao'] !== '' && !TributacaoRules::cfopValido($v['cfop_padrao'])) {
            $e['cfop_padrao'] = 'O CFOP deve ter 4 dígitos.';
        }
        if (!TributacaoRules::situacaoValida($v['situacao_icms'])) {
            $e['situacao_icms'] = 'Selecione a situação tributária do ICMS.';
        }
        if (!TributacaoRules::aliquotaValida($v['aliquota_icms'])) {
            $e['aliquota_icms'] = 'A alíquota de ICMS deve estar entre 0 e 100.';
        } elseif (TributacaoRules::semIcms($v['situacao_icms']) && (float) $v['aliquota_icms'] > 0) {
            $e['aliquota_icms'] = 'Esta situação tributária não admite alíquota de ICMS. Use 0.';
        }

        if ($v['cst_ipi'] !== '' && !TributacaoRules::cstIpiValido($v['cst_ipi'])) {
            $e['cst_ipi'] = 'CST de IPI inválido.';
        }
        if (!TributacaoRules::aliquotaValida($v['aliquota_ipi'])) {
            $e['aliquota_ipi'] = 'Alíquota de IPI entre 0 e 100.';
        }
        if ($v['cst_pis'] !== '' && !TributacaoRules::cstPisCofinsValido($v['cst_pis'])) {
            $e['cst_pis'] = 'CST de PIS inválido.';
        }
        if (!TributacaoRules::aliquotaValida($v['aliquota_pis'])) {
            $e['aliquota_pis'] = 'Alíquota de PIS entre 0 e 100.';
        }
        if ($v['cst_cofins'] !== '' && !TributacaoRules::cstPisCofinsValido($v['cst_cofins'])) {
            $e['cst_cofins'] = 'CST de COFINS inválido.';
        }
        if (!TributacaoRules::aliquotaValida($v['aliquota_cofins'])) {
            $e['aliquota_cofins'] = 'Alíquota de COFINS entre 0 e 100.';
        }

        return $e;
    }

    private function apply(FiscalNcm $n, array $v, int $tenant): void
    {
        $n->setEstabelecimentoId($tenant)
            ->setCodigo($v['codigo'])
            ->setDescricao($v['descricao'])
            ->setCest($v['cest'] !== '' ? $v['cest'] : null)
            ->setCfopPadrao($v['cfop_padrao'] !== '' ? $v['cfop_padrao'] : null)
            ->setSituacaoIcms($v['situacao_icms'])
            ->setAliquotaIcms($v['aliquota_icms'])
            ->setCstIpi($v['cst_ipi'] !== '' ? $v['cst_ipi'] : null)
            ->setAliquotaIpi($v['aliquota_ipi'])
            ->setCstPis($v['cst_pis'] !== '' ? $v['cst_pis'] : null)
            ->setAliquotaPis($v['aliquota_pis'])
            ->setCstCofins($v['cst_cofins'] !== '' ? $v['cst_cofins'] : null)
            ->setAliquotaCofins($v['aliquota_cofins'])
            ->setAtivo($v['ativo']);
    }
}
