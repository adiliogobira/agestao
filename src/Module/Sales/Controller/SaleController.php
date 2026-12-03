<?php
namespace App\Module\Sales\Controller;

use App\Module\Product\Entity\Product;
use App\Module\Product\Service\PriceCalculator;
use App\Module\Establishment\Entity\EstablishmentSetting;
use App\Module\Sales\Entity\Sale;
use App\Module\Sales\Entity\SaleItem;
use App\Module\Payment\Entity\Payment;
use App\Module\Cashier\Entity\CashMovement;
use App\Module\Shared\Http\AjaxResponder;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
final class SaleController extends AbstractController
{
    #[Route('/vendas/nova', name: 'sale_new', methods: ['GET','POST'])]
    public function new(Request $request, EntityManagerInterface $em, PriceCalculator $calculator, LoggerInterface $logger): Response
    {
        if ($request->isMethod('GET')) return $this->render('sales/new.html.twig');

        $ajax = AjaxResponder::isAjax($request);
        if (!$this->isCsrfTokenValid('sale_form', (string) $request->request->get('_token'))) {
            if ($ajax) return AjaxResponder::error('Sua sessão de formulário expirou. Recarregue a página e tente novamente.', 403);
            throw $this->createAccessDeniedException();
        }

        $tenant = $this->getUser()->getEstabelecimentoId();
        $ids = $request->request->all('produto_id');
        $qtys = $request->request->all('quantidade');
        $setting = $em->find(EstablishmentSetting::class, $tenant);
        $lines = []; $subtotal = 0.0;
        foreach ($ids as $i => $id) {
            $p = $em->getRepository(Product::class)->find((int) $id);
            $qty = (float) ($qtys[$i] ?? 0);
            if (!$p || $p->getEstabelecimentoId() !== $tenant || $qty <= 0) continue;
            $unit = (float) $calculator->calculate($p, $setting?->getAliquotaGlobal());
            $total = round($unit * $qty, 2); $subtotal += $total;
            $lines[] = [$p, $qty, $unit, $total];
        }
        if (!$lines) return $this->falha($ajax, 'Adicione ao menos um produto.');

        $discount = max(0, (float) str_replace(',', '.', (string) $request->request->get('desconto', '0')));
        $total = max(0, round($subtotal - $discount, 2));
        $methods = $request->request->all('pagamento_forma');
        $values = $request->request->all('pagamento_valor');
        $sum = 0.0; $payments = [];
        foreach ($methods as $i => $method) {
            $value = (float) str_replace(',', '.', (string) ($values[$i] ?? 0));
            if ($value > 0 && in_array($method, ['DINHEIRO','CREDITO','DEBITO','PIX'], true)) { $sum += $value; $payments[] = [$method, $value]; }
        }
        if (round($sum, 2) !== $total) return $this->falha($ajax, 'A soma dos pagamentos precisa ser igual ao total da venda.');

        $conn = $em->getConnection(); $conn->beginTransaction();
        try {
            $sale = (new Sale())->setEstabelecimentoId($tenant)->setNumero('V'.date('YmdHis').random_int(10,99))
                ->setCriadaEm(new \DateTimeImmutable())->setSubtotal(number_format($subtotal,2,'.',''))
                ->setDesconto(number_format($discount,2,'.',''))->setTotal(number_format($total,2,'.',''))
                ->setUsuarioId($this->getUser()->getId());
            $em->persist($sale);
            foreach ($lines as [$p,$qty,$unit,$lineTotal]) {
                $item = (new SaleItem())->setVenda($sale)->setProdutoId($p->getId())->setDescricao($p->getNome())
                    ->setQuantidade(number_format($qty,3,'.',''))->setPrecoUnitario(number_format($unit,2,'.',''))->setTotal(number_format($lineTotal,2,'.',''));
                $em->persist($item);
            }
            foreach ($payments as [$method,$value]) {
                $payment = (new Payment())->setVenda($sale)->setForma($method)->setValor(number_format($value,2,'.',''));
                $em->persist($payment);
                $movement = new CashMovement();
                $ref = new \ReflectionClass($movement);
                foreach (['estabelecimentoId'=>$tenant, 'ocorridaEm'=>new \DateTimeImmutable(), 'tipo'=>'ENTRADA', 'origem'=>$method, 'valor'=>number_format($value,2,'.',''), 'descricao'=>'Recebimento venda '.$sale->getNumero(), 'vendaId'=>null] as $prop=>$val) {
                    if ($ref->hasProperty($prop)) { $property=$ref->getProperty($prop); $property->setAccessible(true); $property->setValue($movement,$val); }
                }
                $em->persist($movement);
            }
            $em->flush();
            $conn->commit();
        } catch (\Throwable $e) {
            $conn->rollBack();
            if (!$ajax) throw $e;
            $logger->error('Falha ao registrar venda.', ['exception' => $e]);
            return AjaxResponder::error('Não foi possível registrar a venda. Tente novamente.', 500);
        }

        if ($ajax) {
            return AjaxResponder::success('Venda registrada com sucesso.', [
                'numero' => $sale->getNumero(),
                'total'  => number_format($total, 2, ',', '.'),
            ]);
        }
        return $this->redirectToRoute('sale_new', ['success' => 1]);
    }

    private function falha(bool $ajax, string $mensagem): Response
    {
        if ($ajax) return AjaxResponder::error($mensagem, 422);
        return $this->render('sales/new.html.twig', ['error' => $mensagem]);
    }
}
