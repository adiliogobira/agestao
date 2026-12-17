<?php
declare(strict_types=1);

namespace App\Module\ConsumoInterno\Controller;

use App\Module\ConsumoInterno\Service\ColaboradorService;
use App\Module\ConsumoInterno\Service\ConsumoConfig;
use App\Module\ConsumoInterno\Service\ConsumoRelatorioService;
use App\Module\ConsumoInterno\Service\ConsumoService;
use App\Module\ConsumoInterno\Service\NumeroMonetario;
use App\Module\ConsumoInterno\Service\PoliticaCobranca;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Consumo interno de colaboradores. Leitura do histórico fica disponível mesmo com o módulo desabilitado;
 * registros, pagamentos e cancelamentos exigem o módulo habilitado (checado também no serviço).
 */
#[IsGranted('ROLE_USER')]
#[Route('/consumo-interno')]
final class ConsumoInternoController extends AbstractController
{
    private const CARRINHO = 'consumo_carrinho';

    public function __construct(
        private readonly ConsumoService $consumo,
        private readonly ConsumoRelatorioService $relatorios,
        private readonly ColaboradorService $colaboradores,
        private readonly ConsumoConfig $config,
        private readonly Connection $db,
    ) {}

    #[Route('', name: 'consumo_index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        [$inicio, $fim] = $this->periodo($request);
        $colaboradorId = $request->query->getInt('colaborador_id') ?: null;
        $tenant = $this->tenant();

        return $this->render('consumo_interno/index.html.twig', [
            'operacoes' => $this->relatorios->operacoes($tenant, $inicio, $fim, $colaboradorId, $request->query->getBoolean('cancelados')),
            'colaboradores' => $this->colaboradores->listar($tenant),
            'inicio' => $inicio, 'fim' => $fim, 'colaboradorId' => $colaboradorId,
            'habilitado' => $this->config->habilitado($tenant),
        ]);
    }

    #[Route('/novo', name: 'consumo_novo', methods: ['GET'])]
    public function novo(Request $request): Response
    {
        $tenant = $this->tenant();
        if (!$this->config->habilitado($tenant)) {
            $this->addFlash('warning', 'O consumo interno está desabilitado. Ative em Configurações para registrar retiradas.');

            return $this->redirectToRoute('consumo_index');
        }

        $busca = trim((string) $request->query->get('q', ''));
        $resultados = $busca === '' ? [] : $this->db->fetchAllAssociative(
            'SELECT id, nome, sku, ean, preco, unidade FROM produto
             WHERE estabelecimento_id = ? AND ativo = 1 AND (nome LIKE ? OR sku = ? OR ean = ?)
             ORDER BY nome LIMIT 15',
            [$tenant, '%'.$busca.'%', $busca, $busca]
        );

        $carrinho = $this->carrinho($request);
        $resumo = $this->resumo($tenant, $carrinho);

        return $this->render('consumo_interno/novo.html.twig', [
            'busca' => $busca,
            'resultados' => $resultados,
            'carrinho' => $carrinho,
            'resumo' => $resumo,
            'colaboradores' => $this->colaboradores->listar($tenant, false),
            'politica' => $this->config->obter($tenant)['politica'],
        ]);
    }

    #[Route('/novo/item', name: 'consumo_item_adicionar', methods: ['POST'])]
    public function adicionarItem(Request $request): Response
    {
        $this->validarCsrf('consumo_item', $request);
        $tenant = $this->tenant();
        $produtoId = $request->request->getInt('produto_id');
        $quantidade = str_replace(',', '.', trim((string) $request->request->get('quantidade', '1')));
        $desconto = str_replace(',', '.', trim((string) $request->request->get('desconto', '0')));

        $existe = $this->db->fetchOne('SELECT 1 FROM produto WHERE id = ? AND estabelecimento_id = ? AND ativo = 1', [$produtoId, $tenant]);
        if (!$existe) {
            $this->addFlash('danger', 'Produto não encontrado ou inativo.');
        } elseif (!preg_match('/^\d{1,6}(\.\d{1,3})?$/', $quantidade) || (float) $quantidade <= 0) {
            $this->addFlash('danger', 'Quantidade inválida.');
        } elseif (!preg_match('/^\d{1,8}(\.\d{1,2})?$/', $desconto)) {
            $this->addFlash('danger', 'Desconto inválido.');
        } else {
            $carrinho = $this->carrinho($request);
            $carrinho[$produtoId] = ['produto_id' => $produtoId, 'quantidade' => $quantidade, 'desconto' => $desconto];
            $request->getSession()->set(self::CARRINHO, $carrinho);
        }

        return $this->redirectToRoute('consumo_novo', ['q' => $request->request->get('q', '')]);
    }

    #[Route('/novo/item/{produto}/remover', name: 'consumo_item_remover', requirements: ['produto' => '\d+'], methods: ['POST'])]
    public function removerItem(int $produto, Request $request): Response
    {
        $this->validarCsrf('consumo_item_'.$produto, $request);
        $carrinho = $this->carrinho($request);
        unset($carrinho[$produto]);
        $request->getSession()->set(self::CARRINHO, $carrinho);

        return $this->redirectToRoute('consumo_novo');
    }

    #[Route('/novo/confirmar', name: 'consumo_confirmar', methods: ['POST'])]
    public function confirmar(Request $request): Response
    {
        $this->validarCsrf('consumo_confirmar', $request);
        $usuario = $this->getUser()->getId();
        $tenant = $this->tenant();
        $carrinho = $this->carrinho($request);
        $colaboradorId = $request->request->getInt('colaborador_id') ?: null;
        $colaboradorNome = trim((string) $request->request->get('colaborador_nome', ''));
        $observacao = trim((string) $request->request->get('observacao', ''));

        try {
            $consumoId = $this->consumo->registrar(
                $tenant, $usuario, $colaboradorId, $colaboradorId === null ? $colaboradorNome : null,
                array_values($carrinho), $observacao
            );
            $request->getSession()->remove(self::CARRINHO);
            $this->addFlash('success', 'Retirada registrada. Os valores e o estoque já estão atualizados.');

            return $this->redirectToRoute('consumo_ver', ['id' => $consumoId]);
        } catch (\DomainException $e) {
            $this->addFlash('danger', $e->getMessage());

            return $this->redirectToRoute('consumo_novo');
        }
    }

    #[Route('/{id}', name: 'consumo_ver', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function ver(int $id): Response
    {
        $consumo = $this->consumoDoTenant($id);

        return $this->render('consumo_interno/ver.html.twig', [
            'c' => $consumo,
            'itens' => $this->db->fetchAllAssociative('SELECT * FROM venda_item WHERE venda_id = ? ORDER BY id', [$consumo['venda_id']]),
            'pagamentos' => $this->db->fetchAllAssociative('SELECT * FROM consumo_pagamento WHERE consumo_id = ? ORDER BY id', [$id]),
            'habilitado' => $this->config->habilitado($this->tenant()),
        ]);
    }

    #[Route('/{id}/pagar', name: 'consumo_pagar', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function pagar(int $id, Request $request): Response
    {
        $this->consumoDoTenant($id);
        $this->validarCsrf('consumo_pagar_'.$id, $request);
        try {
            $this->consumo->pagar(
                $this->tenant(), $id,
                (string) $request->request->get('valor', ''),
                (string) $request->request->get('forma', ''),
                (string) $request->request->get('data_pagamento', date('Y-m-d H:i:s')),
                trim((string) $request->request->get('observacao', '')) ?: null,
                $this->getUser()->getId(),
                $request->request->getBoolean('receber_no_caixa')
            );
            $this->addFlash('success', 'Pagamento registrado.');
        } catch (\DomainException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirectToRoute('consumo_ver', ['id' => $id]);
    }

    #[Route('/{id}/cancelar', name: 'consumo_cancelar', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function cancelar(int $id, Request $request): Response
    {
        $this->consumoDoTenant($id);
        $this->validarCsrf('consumo_cancelar_'.$id, $request);
        try {
            $this->consumo->cancelar($this->tenant(), $id, $this->getUser()->getId(), (string) $request->request->get('motivo', ''));
            $this->addFlash('success', 'Consumo cancelado: estoque devolvido e pagamentos estornados.');
        } catch (\DomainException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirectToRoute('consumo_ver', ['id' => $id]);
    }

    #[Route('/colaboradores/lista', name: 'consumo_colaboradores', methods: ['GET'])]
    public function colaboradores(): Response
    {
        return $this->render('consumo_interno/colaboradores.html.twig', [
            'colaboradores' => $this->colaboradores->listar($this->tenant()),
        ]);
    }

    #[Route('/colaboradores/novo', name: 'consumo_colaborador_novo', methods: ['POST'])]
    public function novoColaborador(Request $request): Response
    {
        $this->validarCsrf('consumo_colaborador', $request);
        try {
            $this->colaboradores->obterOuCriar($this->tenant(), (string) $request->request->get('nome', ''));
            $this->addFlash('success', 'Colaborador cadastrado.');
        } catch (\DomainException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirectToRoute('consumo_colaboradores');
    }

    #[Route('/colaboradores/{id}/situacao', name: 'consumo_colaborador_situacao', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function situacaoColaborador(int $id, Request $request): Response
    {
        $this->validarCsrf('consumo_colaborador_'.$id, $request);
        try {
            $this->colaboradores->alterarSituacao($this->tenant(), $id, $request->request->getBoolean('ativo'));
            $this->addFlash('success', 'Situação do colaborador atualizada. O histórico foi preservado.');
        } catch (\DomainException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirectToRoute('consumo_colaboradores');
    }

    #[Route('/relatorios/geral', name: 'consumo_relatorios', methods: ['GET'])]
    public function relatorio(Request $request): Response
    {
        [$inicio, $fim] = $this->periodo($request);
        $colaboradorId = $request->query->getInt('colaborador_id') ?: null;
        $situacao = (string) $request->query->get('situacao', '');
        $tenant = $this->tenant();
        $dados = $this->relatorios->consolidado($tenant, $inicio, $fim, $colaboradorId, $situacao ?: null);

        if ($request->query->get('formato') === 'csv') {
            return $this->csv('consumo-interno-'.$inicio.'-a-'.$fim.'.csv', $dados['linhas'], [
                'colaborador' => 'nome', 'operacoes' => 'operacoes', 'produtos' => 'produtos', 'original' => 'original',
                'descontos' => 'descontos', 'subsidio' => 'subsidio', 'devido' => 'devido', 'pago' => 'pago', 'pendente' => 'pendente',
            ]);
        }

        return $this->render('consumo_interno/relatorios.html.twig', [
            'linhas' => $dados['linhas'],
            'totais' => $dados['totais'],
            'inicio' => $inicio, 'fim' => $fim,
            'colaboradores' => $this->colaboradores->listar($tenant),
            'colaboradorId' => $colaboradorId, 'situacao' => $situacao,
        ]);
    }

    #[Route('/relatorios/colaborador/{id}', name: 'consumo_relatorio_colaborador', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function detalheColaborador(int $id, Request $request): Response
    {
        [$inicio, $fim] = $this->periodo($request);
        $tenant = $this->tenant();
        $colab = $this->db->fetchAssociative('SELECT * FROM colaborador_consumo WHERE id = ? AND estabelecimento_id = ?', [$id, $tenant]);
        if ($colab === false) {
            throw $this->createNotFoundException();
        }

        $operacoes = $this->relatorios->operacoes($tenant, $inicio, $fim, $id, $request->query->getBoolean('cancelados'));
        if ($request->query->get('formato') === 'csv') {
            return $this->csv('consumo-'.$colab['nome'].'-'.$inicio.'-a-'.$fim.'.csv', $operacoes, [
                'data' => 'criada_em', 'numero' => 'numero', 'produtos' => 'produtos', 'original' => 'valor_original',
                'descontos' => 'desconto', 'subsidio' => 'subsidio', 'devido' => 'valor_devido', 'pago' => 'valor_pago',
                'pendente' => 'saldo_pendente', 'situacao' => 'situacao',
            ]);
        }

        return $this->render('consumo_interno/relatorio_colaborador.html.twig', [
            'colab' => $colab, 'operacoes' => $operacoes, 'inicio' => $inicio, 'fim' => $fim,
        ]);
    }

    /** Carrinho da sessão: [produto_id => linha]. */
    private function carrinho(Request $request): array
    {
        return $request->getSession()->get(self::CARRINHO, []);
    }

    /**
     * Prévia da retirada antes da confirmação. Mesma regra do registro (PoliticaCobranca).
     *
     * @return array{linhas: list<array<string, mixed>>, original: int, desconto: int, subsidio: int, devido: int, erros: list<string>}
     */
    private function resumo(int $tenant, array $carrinho): array
    {
        $cfg = $this->config->obter($tenant);
        $linhas = [];
        $erros = [];
        $totais = ['original' => 0, 'desconto' => 0, 'subsidio' => 0, 'devido' => 0];

        foreach ($carrinho as $item) {
            $p = $this->db->fetchAssociative('SELECT nome, preco, unidade FROM produto WHERE id = ? AND estabelecimento_id = ?', [$item['produto_id'], $tenant]);
            if ($p === false) {
                $erros[] = "Produto {$item['produto_id']} não encontrado.";
                continue;
            }
            try {
                $qtdMil = (int) round((float) $item['quantidade'] * 1000);
                $calc = PoliticaCobranca::calcular($cfg['politica'], NumeroMonetario::centavos((string) $p['preco']), $qtdMil, $cfg['desconto_bp'], NumeroMonetario::centavos((string) $item['desconto']));
            } catch (\DomainException $e) {
                $erros[] = $p['nome'].': '.$e->getMessage();
                continue;
            }
            foreach (['original', 'desconto', 'subsidio', 'devido'] as $k) {
                $totais[$k] += $calc[$k];
            }
            $linhas[] = ['produto_id' => $item['produto_id'], 'nome' => $p['nome'], 'unidade' => $p['unidade'], 'quantidade' => $item['quantidade'], 'calc' => $calc];
        }

        return ['linhas' => $linhas] + $totais + ['erros' => $erros];
    }

    /** @return array{0: string, 1: string} período de datas, por mês de referência ou intervalo */
    private function periodo(Request $request): array
    {
        if (preg_match('/^\d{4}-\d{2}$/', (string) $request->query->get('mes', ''))) {
            $mes = (string) $request->query->get('mes');

            return [$mes.'-01', (new \DateTimeImmutable($mes.'-01'))->modify('last day of this month')->format('Y-m-d')];
        }
        $inicio = (string) $request->query->get('inicio', date('Y-m-01'));
        $fim = (string) $request->query->get('fim', date('Y-m-d'));

        return [$this->data($inicio) ? $inicio : date('Y-m-01'), $this->data($fim) ? $fim : date('Y-m-d')];
    }

    private function data(string $d): bool
    {
        return (bool) preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    /** @return array<string, mixed> consumo do estabelecimento logado; 404 para qualquer outro */
    private function consumoDoTenant(int $id): array
    {
        $c = $this->db->fetchAssociative(
            'SELECT c.*, v.numero, v.criada_em, v.status AS venda_status, col.nome AS colaborador_nome
             FROM consumo_interno c JOIN venda v ON v.id = c.venda_id JOIN colaborador_consumo col ON col.id = c.colaborador_id
             WHERE c.id = ? AND c.estabelecimento_id = ?',
            [$id, $this->tenant()]
        );
        if ($c === false) {
            throw $this->createNotFoundException();
        }

        return $c;
    }

    /** @param list<array<string, mixed>> $linhas @param array<string, string> $colunas rótulo => chave */
    private function csv(string $nome, array $linhas, array $colunas): Response
    {
        $saida = fopen('php://temp', 'r+');
        fwrite($saida, "\xEF\xBB\xBF");
        fputcsv($saida, array_keys($colunas), ';');
        foreach ($linhas as $l) {
            fputcsv($saida, array_map(static fn (string $k) => str_replace('.', ',', (string) ($l[$k] ?? '')), array_values($colunas)), ';');
        }
        rewind($saida);
        $conteudo = stream_get_contents($saida);

        return new Response($conteudo, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.str_replace(' ', '-', $nome).'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function validarCsrf(string $id, Request $request): void
    {
        if (!$this->isCsrfTokenValid($id, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
    }

    private function tenant(): int
    {
        return $this->getUser()->getEstabelecimentoId();
    }
}
