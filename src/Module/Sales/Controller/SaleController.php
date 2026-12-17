<?php
namespace App\Module\Sales\Controller;

use App\Module\Fiscal\Nfe\Service\ModeloNotaPdv;
use App\Module\Fiscal\Nfe\Service\NfeEmissionService;
use App\Module\Platform\Billing\Gate\PlanoGate;

use App\Module\Product\Entity\Product;
use App\Module\Product\Service\PriceCalculator;
use App\Module\Establishment\Entity\EstablishmentSetting;
use App\Module\Sales\Entity\Sale;
use App\Module\Sales\Entity\SaleItem;
use App\Module\Sales\Entity\SaleDelivery;
use App\Module\Customer\Entity\Customer;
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
#[\App\Module\Platform\Billing\Gate\PlanoRecurso('pdv')]
final class SaleController extends AbstractController
{
    #[Route('/vendas/nova', name: 'sale_new', methods: ['GET','POST'])]
    public function new(Request $request, EntityManagerInterface $em, PriceCalculator $calculator, LoggerInterface $logger, PlanoGate $gate, NfeEmissionService $nfe): Response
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

        // Cliente é opcional (sem seleção = consumidor final). Os dados são copiados do cadastro atual.
        $customer = null;
        $customerId = (int) $request->request->get('cliente_id', 0);
        if ($customerId > 0) {
            $customer = $em->getRepository(Customer::class)->find($customerId);
            if (!$customer || $customer->getEstabelecimentoId() !== $tenant || !$customer->isAtivo()) {
                return $this->falha($ajax, 'Cliente não encontrado ou inativo. Selecione o cliente novamente.');
            }
        }
        $sendEmail = $request->request->getBoolean('enviar_nota_email');
        $delivery = $request->request->get('tipo_atendimento') === 'ENTREGA';
        $address = $customer?->getEnderecoEntrega();

        if ($sendEmail && !$customer?->getEmail()) {
            return $this->falha($ajax, 'Para enviar a nota por e-mail, selecione um cliente com e-mail cadastrado.');
        }
        if ($delivery && $address === null) {
            return $this->falha($ajax, 'Para entrega, selecione um cliente com endereço de entrega cadastrado.');
        }

        // Recursos do plano: estes são checados antes de gravar, para não registrar venda não permitida.
        $tenantPlano = $tenant;
        if (count($payments) > 1 && !$gate->permite($tenantPlano, 'pdv_pagamento_multiplo')) {
            return $this->falha($ajax, 'Seu plano não inclui pagamento dividido em mais de uma forma.');
        }
        if ($delivery && !$gate->permite($tenantPlano, 'cliente_entrega')) {
            return $this->falha($ajax, 'Seu plano não inclui venda com entrega.');
        }
        if ($sendEmail && !$gate->permite($tenantPlano, 'nota_email')) {
            return $this->falha($ajax, 'Seu plano não inclui envio de nota por e-mail.');
        }

        $conn = $em->getConnection(); $conn->beginTransaction();
        try {
            $sale = (new Sale())->setEstabelecimentoId($tenant)->setNumero('V'.date('YmdHis').random_int(10,99))
                ->setCriadaEm(new \DateTimeImmutable())->setSubtotal(number_format($subtotal,2,'.',''))
                ->setDesconto(number_format($discount,2,'.',''))->setTotal(number_format($total,2,'.',''))
                ->setUsuarioId($this->getUser()->getId())
                ->setCliente($customer)
                ->setClienteNome($customer?->getNome())
                ->setClienteCpf($customer?->getCpf())
                ->setClienteEmail($customer?->getEmail())
                ->setEnviarNotaEmail($sendEmail)
                ->setTipoAtendimento($delivery ? 'ENTREGA' : 'BALCAO');
            $em->persist($sale);
            if ($delivery) {
                $em->persist((new SaleDelivery())->setVenda($sale)->setCep($address->getCep())
                    ->setLogradouro($address->getLogradouro())->setNumero($address->getNumero())
                    ->setComplemento($address->getComplemento())->setBairro($address->getBairro())
                    ->setCidade($address->getCidade())->setUf($address->getUf()));
            }
            foreach ($lines as [$p,$qty,$unit,$lineTotal]) {
                $item = (new SaleItem())->setVenda($sale)->setProdutoId($p->getId())->setDescricao($p->getNome())
                    ->setQuantidade(number_format($qty,3,'.',''))->setPrecoUnitario(number_format($unit,2,'.',''))->setTotal(number_format($lineTotal,2,'.',''));
                $em->persist($item);
            }
            foreach ($payments as [$method,$value]) {
                $payment = (new Payment())->setVenda($sale)->setForma($method)->setValor(number_format($value,2,'.',''));
                $em->persist($payment);
                $movement = (new CashMovement())->setEstabelecimentoId($tenant)
                    ->setOcorridaEm(new \DateTimeImmutable())->setTipo('ENTRADA')->setOrigem($method)
                    ->setValor(number_format($value,2,'.',''))->setDescricao('Recebimento venda '.$sale->getNumero())
                    ->setVenda($sale);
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

        // Emissão automática: só quando habilitada na configuração. Falha de nota não desfaz a venda.
        $aviso = null; $nota = null;
        if ($setting?->isEmitirNfePdv()) {
            $modelo = ModeloNotaPdv::modelo($delivery, $setting->getModeloNotaPdv());
            $nomeDoc = $modelo === 55 ? 'NF-e' : 'NFC-e';
            if (!$gate->permite($tenant, $modelo === 55 ? 'nfe' : 'nfce')) {
                $aviso = 'Venda registrada. Seu plano não inclui emissão de '.$nomeDoc.', então a nota não foi emitida.';
            } else {
                try {
                    $doc = $nfe->emitir($sale, $tenant, $modelo);
                    $nota = $nomeDoc.' nº '.$doc->getNumero().': '.strtolower(str_replace('_', ' ', $doc->getStatus()));
                } catch (\Throwable $e) {
                    $aviso = 'Venda registrada, mas a '.$nomeDoc.' não foi emitida: '.$e->getMessage();
                }
            }
        }

        if ($ajax) {
            return AjaxResponder::success('Venda registrada com sucesso.', [
                'numero' => $sale->getNumero(),
                'total'  => number_format($total, 2, ',', '.'),
                'cliente' => $sale->getNomeCliente(),
                'aviso' => $aviso,
                'nota' => $nota,
            ]);
        }
        if ($aviso !== null) $this->addFlash('warning', $aviso);
        if ($nota !== null) $this->addFlash('info', $nota);
        return $this->redirectToRoute('sale_new', ['success' => 1]);
    }

    private function falha(bool $ajax, string $mensagem): Response
    {
        if ($ajax) return AjaxResponder::error($mensagem, 422);
        return $this->render('sales/new.html.twig', ['error' => $mensagem]);
    }
}
