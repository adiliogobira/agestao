<?php
declare(strict_types=1);

namespace App\Module\Platform\Controller;

use App\Module\Platform\Billing\BillingService;
use App\Module\Platform\Billing\MercadoPagoAssinatura;
use App\Module\Platform\Billing\MercadoPagoClient;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Notificações do Mercado Pago. Confere a assinatura do cabeçalho e consulta o recurso na API
 * antes de mudar qualquer coisa: o corpo da notificação nunca é tratado como verdade.
 */
final class MercadoPagoWebhookController extends AbstractController
{
    public function __construct(
        private readonly BillingService $billing,
        private readonly MercadoPagoClient $mp,
        private readonly LoggerInterface $logger,
        #[Autowire('%mercadopago_webhook_secret%')] private readonly string $segredo,
    ) {}

    #[Route('/webhooks/mercadopago', name: 'webhook_mercadopago', methods: ['POST'])]
    public function __invoke(Request $request): Response
    {
        $corpo = json_decode((string) $request->getContent(), true) ?: [];
        $tipo = (string) ($corpo['type'] ?? $request->query->get('type', $request->query->get('topic', '')));
        $dataId = (string) ($corpo['data']['id'] ?? $request->query->get('data_id', $request->query->get('id', '')));

        if (!MercadoPagoAssinatura::validar(
            (string) $request->headers->get('x-signature', ''),
            (string) $request->headers->get('x-request-id', ''),
            $dataId,
            $this->segredo
        )) {
            $this->logger->warning('Webhook Mercado Pago recusado: assinatura inválida.');

            return new Response('assinatura inválida', 401);
        }

        try {
            match ($tipo) {
                'payment' => $this->pagamento($dataId),
                'subscription_preapproval' => $this->billing->sincronizarCartao($dataId),
                default => null,
            };
        } catch (\Throwable $e) {
            // 500 faz o Mercado Pago reenviar a notificação depois.
            $this->logger->error('Falha ao processar webhook do Mercado Pago.', ['tipo' => $tipo, 'id' => $dataId, 'erro' => $e->getMessage()]);

            return new Response('erro temporário', 500);
        }

        return new Response('ok', 200);
    }

    private function pagamento(string $id): void
    {
        $pagamento = $this->mp->obterPagamento($id);
        if (($pagamento['status'] ?? '') !== 'approved') {
            return;
        }

        $referencia = (string) ($pagamento['external_reference'] ?? '');
        $tenant = $this->billing->tenantDaReferencia($referencia);
        if ($tenant === null) {
            return;
        }
        $faturaId = preg_match('/fatura:(\d+)/', $referencia, $m) ? (int) $m[1] : null;

        $this->billing->registrarPagamentoAprovado(
            $tenant,
            (string) $pagamento['id'],
            (float) $pagamento['transaction_amount'],
            $faturaId,
            new \DateTimeImmutable((string) ($pagamento['date_approved'] ?? 'now'))
        );
    }
}
