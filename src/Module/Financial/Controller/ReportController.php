<?php
namespace App\Module\Financial\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
final class ReportController extends AbstractController
{
    private const CLIENTE_PADRAO = 'Consumidor Final';
    private const LIMITE_DETALHE = 500;

    #[\App\Module\Platform\Billing\Gate\PlanoRecurso('rel_caixa')]
    #[Route('/relatorios/livro-caixa', name: 'cashbook_report', methods: ['GET'])]
    public function cashbook(Request $request, Connection $db): Response
    {
        [$from, $to] = $this->periodo($request);
        // Movimentações de venda mostram o cliente; movimentações avulsas do caixa ficam sem cliente (nulo).
        $cliente = "CASE WHEN m.venda_id IS NULL THEN NULL ELSE COALESCE(v.cliente_nome, '".self::CLIENTE_PADRAO."') END";

        $rows = $db->fetchAllAssociative(
            "SELECT DATE(m.ocorrida_em) dia, m.tipo, m.origem, m.descricao, $cliente cliente, SUM(m.valor) valor
             FROM caixa_movimentacao m
             LEFT JOIN venda v ON v.id = m.venda_id
             WHERE m.estabelecimento_id = :tenant AND DATE(m.ocorrida_em) BETWEEN :de AND :ate
             GROUP BY DATE(m.ocorrida_em), m.tipo, m.origem, m.descricao, cliente
             ORDER BY dia",
            ['tenant' => $this->getUser()->getEstabelecimentoId(), 'de' => $from, 'ate' => $to]
        );

        return $this->render('reports/cashbook.html.twig', ['rows' => $rows, 'de' => $from, 'ate' => $to]);
    }

    #[\App\Module\Platform\Billing\Gate\PlanoRecurso('rel_vendas')]
    #[Route('/relatorios/vendas', name: 'sales_report', methods: ['GET'])]
    public function sales(Request $request, Connection $db): Response
    {
        [$from, $to] = $this->periodo($request);
        $cliente = trim((string) $request->query->get('cliente', ''));
        $nome = "COALESCE(v.cliente_nome, '".self::CLIENTE_PADRAO."')";

        $where = "v.estabelecimento_id = :tenant AND v.status = 'CONCLUIDA' AND v.tipo_operacao = 'VENDA' AND DATE(v.criada_em) BETWEEN :de AND :ate";
        $params = ['tenant' => $this->getUser()->getEstabelecimentoId(), 'de' => $from, 'ate' => $to];
        if ($cliente !== '') {
            $where .= " AND $nome LIKE :cliente";
            $params['cliente'] = '%'.$cliente.'%';
        }

        $totais = $db->fetchAssociative("SELECT COUNT(*) quantidade, COALESCE(SUM(v.total), 0) total FROM venda v WHERE $where", $params);
        $dias = $db->fetchAllAssociative(
            "SELECT DATE(v.criada_em) dia, COUNT(*) quantidade, SUM(v.total) total FROM venda v WHERE $where GROUP BY DATE(v.criada_em) ORDER BY dia DESC",
            $params
        );
        $porCliente = $db->fetchAllAssociative(
            "SELECT $nome cliente, COUNT(*) quantidade, SUM(v.total) total FROM venda v WHERE $where GROUP BY cliente ORDER BY total DESC",
            $params
        );
        $vendas = $db->fetchAllAssociative(
            "SELECT v.numero, v.criada_em, v.total, v.tipo_atendimento, $nome cliente FROM venda v WHERE $where ORDER BY v.criada_em DESC LIMIT ".self::LIMITE_DETALHE,
            $params
        );

        return $this->render('reports/sales.html.twig', [
            'totais' => $totais, 'dias' => $dias, 'porCliente' => $porCliente, 'vendas' => $vendas,
            'limite' => self::LIMITE_DETALHE, 'de' => $from, 'ate' => $to, 'cliente' => $cliente,
        ]);
    }

    /** Período do filtro (YYYY-MM-DD); datas inválidas voltam ao mês atual. */
    private function periodo(Request $request): array
    {
        $de = (string) $request->query->get('de', '');
        $ate = (string) $request->query->get('ate', '');
        return [
            $this->dataValida($de) ? $de : date('Y-m-01'),
            $this->dataValida($ate) ? $ate : date('Y-m-d'),
        ];
    }

    private function dataValida(string $d): bool
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m)) {
            return false;
        }
        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }
}
