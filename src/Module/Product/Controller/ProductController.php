<?php
declare(strict_types=1);

namespace App\Module\Product\Controller;

use App\Module\Category\Entity\Category;
use App\Module\Fiscal\Entity\FiscalNcm;
use App\Module\Fiscal\Service\TributacaoRules;
use App\Module\Product\Entity\Product;
use App\Module\Shared\Http\AjaxResponder;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
#[Route('/produtos')]
#[\App\Module\Platform\Billing\Gate\PlanoRecurso('produtos')]
final class ProductController extends AbstractController
{
    private const CSRF_EXPIRADO = 'Sua sessão de formulário expirou. Recarregue a página e tente novamente.';
    private const CSRF_FORM = 'product_form';

    #[Route('', name: 'product_index', methods: ['GET'])]
    public function index(EntityManagerInterface $em): Response
    {
        $tenant = $this->getUser()->getEstabelecimentoId();
        $items = $em->getRepository(Product::class)->findBy(['estabelecimentoId' => $tenant], ['nome' => 'ASC']);

        $categorias = [];
        foreach ($em->getRepository(Category::class)->findBy(['estabelecimentoId' => $tenant]) as $c) {
            $categorias[$c->getId()] = $c->getNome();
        }

        return $this->render('product/index.html.twig', ['items' => $items, 'categorias' => $categorias]);
    }

    #[Route('/novo', name: 'product_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $em): Response
    {
        return $this->handleForm($request, $em, new Product(), $this->generateUrl('product_new'), false);
    }

    #[Route('/{id}/editar', name: 'product_edit', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
    public function edit(Product $item, Request $request, EntityManagerInterface $em): Response
    {
        if ($item->getEstabelecimentoId() !== $this->getUser()->getEstabelecimentoId()) {
            throw $this->createNotFoundException();
        }

        return $this->handleForm($request, $em, $item, $this->generateUrl('product_edit', ['id' => $item->getId()]), true);
    }

    private function handleForm(Request $request, EntityManagerInterface $em, Product $item, string $action, bool $editing): Response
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
            $errors = $this->validate($values, $em, $tenant);

            if ($errors === []) {
                $this->apply($item, $values, $tenant);
                try {
                    $em->persist($item);
                    $em->flush();
                } catch (UniqueConstraintViolationException) {
                    $errors = ['sku' => 'Já existe um produto com este SKU.'];
                }
            }

            if ($errors === []) {
                $message = $editing ? 'Produto atualizado com sucesso.' : 'Produto cadastrado com sucesso.';
                if ($ajax) {
                    return AjaxResponder::success($message, ['redirect' => $this->generateUrl('product_index')]);
                }
                return $this->redirectToRoute('product_index');
            }

            if ($ajax) return AjaxResponder::error('Revise os campos destacados.', 422, $errors);
            $error = 'Revise os campos destacados.';
        }

        $categorias = [];
        foreach ($em->getRepository(Category::class)->findBy(['estabelecimentoId' => $tenant, 'ativo' => true], ['nome' => 'ASC']) as $c) {
            $categorias[$c->getId()] = $c->getNome();
        }

        return $this->render('product/form.html.twig', [
            'values'      => $values,
            'errors'      => $errors,
            'error'       => $error,
            'editing'     => $editing,
            'action'      => $action,
            'categorias'  => $categorias,
            'unidades'    => array_combine(TributacaoRules::UNIDADES, TributacaoRules::UNIDADES),
            'origens'     => TributacaoRules::ORIGENS,
            'situacoes'   => TributacaoRules::situacoesAgrupadas(),
            'cstIpi'      => TributacaoRules::CST_IPI,
            'cstPisCofins' => TributacaoRules::CST_PIS_COFINS,
        ]);
    }

    /** Valores exibidos no formulário; no cadastro novo, os padrões do entity. */
    private function valuesFrom(Product $p): array
    {
        return [
            'nome'            => $p->getNome(),
            'sku'             => $p->getSku() ?? '',
            'ean'             => $p->getEan() ?? '',
            'registro_anvisa' => $p->getRegistroAnvisa() ?? '',
            'unidade'         => $p->getUnidade(),
            'categoria_id'    => $p->getCategoriaId() ?? '',
            'preco'           => $this->decimal($p->getPreco()),
            'custo'           => $this->decimal($p->getCusto()),
            'estoque'         => $this->decimal($p->getEstoque()),
            'aliquota'        => $this->decimal($p->getAliquota()),
            'ncm'             => $p->getNcm() ?? '',
            'cest'            => $p->getCest() ?? '',
            'origem'          => (string) $p->getOrigem(),
            'cfop'            => $p->getCfop() ?? '',
            'situacao_icms'   => $p->getSituacaoIcms() ?? '',
            'aliquota_icms'   => $this->decimal($p->getAliquotaIcms()),
            'cst_ipi'         => $p->getCstIpi() ?? '',
            'aliquota_ipi'    => $this->decimal($p->getAliquotaIpi()),
            'cst_pis'         => $p->getCstPis() ?? '',
            'aliquota_pis'    => $this->decimal($p->getAliquotaPis()),
            'cst_cofins'      => $p->getCstCofins() ?? '',
            'aliquota_cofins' => $this->decimal($p->getAliquotaCofins()),
            'ativo'           => $p->isAtivo(),
        ];
    }

    /** Remove zeros à direita do decimal do banco (12.0000 vira 12). */
    private function decimal(string $v): string
    {
        if (!str_contains($v, '.')) {
            return $v;
        }
        return rtrim(rtrim($v, '0'), '.') ?: '0';
    }

    /** Lê o POST e normaliza: documentos e códigos só com dígitos, decimais com ponto. */
    private function readInput(Request $request): array
    {
        $r = $request->request;
        $text = static fn (string $k): string => trim((string) $r->get($k, ''));
        $digits = static fn (string $k): string => preg_replace('/\D+/', '', (string) $r->get($k, '')) ?? '';
        $decimal = static fn (string $k, string $padrao = '0'): string => str_replace(',', '.', trim((string) $r->get($k, ''))) ?: $padrao;

        return [
            'nome'            => preg_replace('/\s+/', ' ', $text('nome')) ?? '',
            'sku'             => $text('sku'),
            'ean'             => $digits('ean'),
            'registro_anvisa' => $digits('registro_anvisa'),
            'unidade'         => mb_strtoupper($text('unidade')),
            'categoria_id'    => (int) $r->get('categoria_id', 0),
            'preco'           => $decimal('preco', ''),
            'custo'           => $decimal('custo'),
            'estoque'         => $decimal('estoque'),
            'aliquota'        => $decimal('aliquota'),
            'ncm'             => $digits('ncm'),
            'cest'            => $digits('cest'),
            'origem'          => $text('origem'),
            'cfop'            => $digits('cfop'),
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

    private function validate(array $v, EntityManagerInterface $em, int $tenant): array
    {
        $e = [];

        // Identificação
        if ($v['nome'] === '' || mb_strlen($v['nome']) > 160) {
            $e['nome'] = 'Informe o nome do produto (até 160 caracteres).';
        }
        if (mb_strlen($v['sku']) > 60) {
            $e['sku'] = 'O SKU aceita até 60 caracteres.';
        }
        if ($v['ean'] !== '' && !TributacaoRules::gtinValido($v['ean'])) {
            $e['ean'] = 'EAN inválido. Confira os dígitos e o dígito verificador.';
        }
        if ($v['registro_anvisa'] !== '' && !TributacaoRules::anvisaValido($v['registro_anvisa'])) {
            $e['registro_anvisa'] = 'O registro ANVISA deve ter 13 dígitos.';
        }
        if (!TributacaoRules::unidadeValida($v['unidade'])) {
            $e['unidade'] = 'Selecione uma unidade comercial.';
        }
        if ($v['categoria_id'] > 0 && $em->getRepository(Category::class)->findOneBy(['id' => $v['categoria_id'], 'estabelecimentoId' => $tenant]) === null) {
            $e['categoria_id'] = 'Categoria não encontrada.';
        }

        // Preço e estoque
        if (!self::valorValido($v['preco'], 2) || $v['preco'] === '') {
            $e['preco'] = 'Informe um preço válido (ex.: 12,90).';
        }
        if (!self::valorValido($v['custo'], 2)) {
            $e['custo'] = 'Informe um custo válido.';
        }
        if (!self::valorValido($v['estoque'], 3)) {
            $e['estoque'] = 'Informe um estoque válido.';
        }
        if (!TributacaoRules::aliquotaValida($v['aliquota'])) {
            $e['aliquota'] = 'A alíquota de precificação deve estar entre 0 e 100.';
        }

        // Classificação fiscal: o NCM precisa estar na tabela do estabelecimento
        if (!TributacaoRules::ncmValido($v['ncm'])) {
            $e['ncm'] = 'O NCM deve ter 8 dígitos.';
        } elseif ($em->getRepository(FiscalNcm::class)->findOneBy(['estabelecimentoId' => $tenant, 'codigo' => $v['ncm'], 'ativo' => true]) === null) {
            $e['ncm'] = 'NCM não cadastrado neste estabelecimento. Cadastre-o em Fiscal › NCM e alíquotas antes de salvar o produto.';
        }
        if ($v['cest'] !== '' && !TributacaoRules::cestValido($v['cest'])) {
            $e['cest'] = 'O CEST deve ter 7 dígitos.';
        }
        if (!TributacaoRules::origemValida($v['origem'])) {
            $e['origem'] = 'Selecione a origem da mercadoria.';
        }
        if (!TributacaoRules::cfopValido($v['cfop'])) {
            $e['cfop'] = 'O CFOP deve ter 4 dígitos.';
        }
        if (!TributacaoRules::situacaoValida($v['situacao_icms'])) {
            $e['situacao_icms'] = 'Selecione a situação tributária do ICMS.';
        }

        // Tributos
        if (!TributacaoRules::aliquotaValida($v['aliquota_icms'])) {
            $e['aliquota_icms'] = 'A alíquota de ICMS deve estar entre 0 e 100.';
        } elseif (TributacaoRules::semIcms($v['situacao_icms']) && (float) $v['aliquota_icms'] > 0) {
            $e['aliquota_icms'] = 'Esta situação tributária não admite alíquota de ICMS. Use 0.';
        }

        if ($v['cst_ipi'] !== '' && !TributacaoRules::cstIpiValido($v['cst_ipi'])) {
            $e['cst_ipi'] = 'CST de IPI inválido.';
        }
        if (!TributacaoRules::aliquotaValida($v['aliquota_ipi'])) {
            $e['aliquota_ipi'] = 'A alíquota de IPI deve estar entre 0 e 100.';
        } elseif ((float) $v['aliquota_ipi'] > 0 && $v['cst_ipi'] === '') {
            $e['cst_ipi'] = 'Informe o CST do IPI quando houver alíquota.';
        }

        if ($v['cst_pis'] !== '' && !TributacaoRules::cstPisCofinsValido($v['cst_pis'])) {
            $e['cst_pis'] = 'CST de PIS inválido.';
        }
        if (!TributacaoRules::aliquotaValida($v['aliquota_pis'])) {
            $e['aliquota_pis'] = 'A alíquota de PIS deve estar entre 0 e 100.';
        } elseif ((float) $v['aliquota_pis'] > 0 && $v['cst_pis'] === '') {
            $e['cst_pis'] = 'Informe o CST do PIS quando houver alíquota.';
        }

        if ($v['cst_cofins'] !== '' && !TributacaoRules::cstPisCofinsValido($v['cst_cofins'])) {
            $e['cst_cofins'] = 'CST de COFINS inválido.';
        }
        if (!TributacaoRules::aliquotaValida($v['aliquota_cofins'])) {
            $e['aliquota_cofins'] = 'A alíquota de COFINS deve estar entre 0 e 100.';
        } elseif ((float) $v['aliquota_cofins'] > 0 && $v['cst_cofins'] === '') {
            $e['cst_cofins'] = 'Informe o CST da COFINS quando houver alíquota.';
        }

        return $e;
    }

    private function apply(Product $p, array $v, int $tenant): void
    {
        // CST tem 2 dígitos (regime normal); CSOSN tem 3 (Simples Nacional).
        $ehCst = strlen($v['situacao_icms']) === 2;

        $p->setEstabelecimentoId($tenant)
            ->setNome($v['nome'])
            ->setSku($v['sku'] !== '' ? $v['sku'] : null)
            ->setEan($v['ean'] !== '' ? $v['ean'] : null)
            ->setRegistroAnvisa($v['registro_anvisa'] !== '' ? $v['registro_anvisa'] : null)
            ->setUnidade($v['unidade'])
            ->setCategoriaId($v['categoria_id'] > 0 ? $v['categoria_id'] : null)
            ->setPreco($v['preco'])
            ->setCusto($v['custo'])
            ->setEstoque($v['estoque'])
            ->setAliquota($v['aliquota'])
            ->setNcm($v['ncm'])
            ->setCest($v['cest'] !== '' ? $v['cest'] : null)
            ->setOrigem((int) $v['origem'])
            ->setCfop($v['cfop'])
            ->setCstIcms($ehCst ? $v['situacao_icms'] : null)
            ->setCsosn($ehCst ? null : $v['situacao_icms'])
            ->setAliquotaIcms($v['aliquota_icms'])
            ->setCstIpi($v['cst_ipi'] !== '' ? $v['cst_ipi'] : null)
            ->setAliquotaIpi($v['aliquota_ipi'])
            ->setCstPis($v['cst_pis'] !== '' ? $v['cst_pis'] : null)
            ->setAliquotaPis($v['aliquota_pis'])
            ->setCstCofins($v['cst_cofins'] !== '' ? $v['cst_cofins'] : null)
            ->setAliquotaCofins($v['aliquota_cofins'])
            ->setAtivo($v['ativo']);
    }

    private static function valorValido(string $v, int $casas): bool
    {
        return (bool) preg_match('/^\d{1,10}(\.\d{1,'.$casas.'})?$/', $v);
    }
}
