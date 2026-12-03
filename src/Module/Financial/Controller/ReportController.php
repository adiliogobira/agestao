<?php
namespace App\Module\Financial\Controller;

use App\Module\Sales\Entity\Sale;
use App\Module\Cashier\Entity\CashMovement;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
final class ReportController extends AbstractController
{
    #[Route('/relatorios/livro-caixa', name: 'cashbook_report', methods: ['GET'])]
    public function cashbook(Request $request, Connection $db): Response
    {
        $from = $request->query->get('de', date('Y-m-01'));
        $to = $request->query->get('ate', date('Y-m-d'));
        $rows = $db->fetchAllAssociative(
            'SELECT DATE(ocorrida_em) dia, tipo, origem, descricao, SUM(valor) valor FROM caixa_movimentacao WHERE estabelecimento_id = :tenant AND DATE(ocorrida_em) BETWEEN :de AND :ate GROUP BY DATE(ocorrida_em), tipo, origem, descricao ORDER BY dia',
            ['tenant'=>$this->getUser()->getEstabelecimentoId(), 'de'=>$from, 'ate'=>$to]
        );
        return $this->render('reports/cashbook.html.twig', ['rows'=>$rows, 'de'=>$from, 'ate'=>$to]);
    }
    #[Route('/relatorios/vendas', name: 'sales_report', methods: ['GET'])]
    public function sales(Connection $db): Response
    {
        $rows = $db->fetchAllAssociative('SELECT DATE(criada_em) dia, COUNT(*) quantidade, SUM(total) total FROM venda WHERE estabelecimento_id = :tenant AND status = "CONCLUIDA" GROUP BY DATE(criada_em) ORDER BY dia DESC LIMIT 90', ['tenant'=>$this->getUser()->getEstabelecimentoId()]);
        return $this->render('reports/sales.html.twig', ['rows'=>$rows]);
    }
}
