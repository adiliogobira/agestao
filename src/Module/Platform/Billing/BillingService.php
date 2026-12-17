<?php
declare(strict_types=1);

namespace App\Module\Platform\Billing;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Assinatura do estabelecimento. Regras:
 *  - Pagamento aprovado (cartão recorrente ou PIX) estende o período e libera o acesso.
 *  - Período vencido além da tolerância suspende o acesso (status_acesso = SUSPENDED).
 *  - Login só entra com status_acesso = ACTIVE (o EstablishmentUserChecker aplica isso).
 *
 * Usa as tabelas de billing já existentes (platform_establishment_billing, platform_invoice).
 */
final class BillingService
{
    public function __construct(
        private readonly Connection $db,
        private readonly MercadoPagoClient $mp,
        private readonly LoggerInterface $logger,
        #[Autowire('%billing_tolerancia_dias%')] private readonly int $toleranciaDias,
        #[Autowire('%app_public_url%')] private readonly string $appUrl,
    ) {}

    public function planos(): array
    {
        return $this->db->fetchAllAssociative('SELECT * FROM plano WHERE ativo = 1 ORDER BY ordem, valor_mensal');
    }

    public function estado(int $tenant): ?array
    {
        $linha = $this->db->fetchAssociative(
            'SELECT b.*, p.nome AS plano_nome, p.valor_mensal AS plano_valor
             FROM platform_establishment_billing b
             LEFT JOIN plano p ON p.id = b.plano_id
             WHERE b.estabelecimento_id = ?',
            [$tenant]
        );

        return $linha ?: null;
    }

    public function statusAcesso(int $tenant): ?string
    {
        $status = $this->db->fetchOne('SELECT status_acesso FROM estabelecimento WHERE id = ?', [$tenant]);

        return $status === false ? null : (string) $status;
    }

    /** Define o plano escolhido. Cria a cobrança se ainda não existir. */
    public function escolherPlano(int $tenant, int $planoId, string $email): void
    {
        $plano = $this->db->fetchAssociative('SELECT * FROM plano WHERE id = ? AND ativo = 1', [$planoId]);
        if (!$plano) {
            throw new \DomainException('Plano não encontrado ou indisponível.');
        }

        $existe = $this->estado($tenant);
        if ($existe === null) {
            $this->db->insert('platform_establishment_billing', [
                'estabelecimento_id' => $tenant,
                'plano' => $plano['nome'],
                'plano_id' => $plano['id'],
                'valor_mensal' => $plano['valor_mensal'],
                'dia_vencimento' => (int) date('d'),
                'email_cobranca' => $email,
                'status_assinatura' => 'PENDING',
                'atualizado_em' => date('Y-m-d H:i:s'),
            ]);
            return;
        }

        $this->db->update('platform_establishment_billing', [
            'plano' => $plano['nome'],
            'plano_id' => $plano['id'],
            'valor_mensal' => $plano['valor_mensal'],
            'email_cobranca' => $email,
            'atualizado_em' => date('Y-m-d H:i:s'),
        ], ['estabelecimento_id' => $tenant]);
    }

    /** Cria a assinatura recorrente no cartão com o token do checkout transparente. */
    public function iniciarCartao(int $tenant, string $tokenCartao, string $email): array
    {
        $estado = $this->estado($tenant);
        if ($estado === null || $estado['plano_id'] === null) {
            throw new \DomainException('Escolha um plano antes de assinar.');
        }

        $resposta = $this->mp->criarAssinaturaCartao([
            'reason' => 'AG Gestão Comercial — plano '.$estado['plano_nome'],
            'external_reference' => 'estab:'.$tenant,
            'payer_email' => $email,
            'card_token_id' => $tokenCartao,
            'auto_recurring' => [
                'frequency' => 1,
                'frequency_type' => 'months',
                'transaction_amount' => (float) $estado['plano_valor'],
                'currency_id' => 'BRL',
                'start_date' => (new \DateTimeImmutable('+1 minute'))->format('Y-m-d\TH:i:s.vP'),
            ],
            'back_url' => $this->appUrl.'/assinatura',
            'status' => 'authorized',
        ], 'assinatura-'.$tenant.'-'.bin2hex(random_bytes(6)));

        $this->db->update('platform_establishment_billing', [
            'gateway' => 'MERCADO_PAGO',
            'gateway_subscription_id' => (string) ($resposta['id'] ?? ''),
            'mp_status' => (string) ($resposta['status'] ?? ''),
            'email_cobranca' => $email,
            'atualizado_em' => date('Y-m-d H:i:s'),
        ], ['estabelecimento_id' => $tenant]);

        return $resposta;
    }

    public function cancelarCartao(int $tenant): void
    {
        $estado = $this->estado($tenant);
        if ($estado === null || empty($estado['gateway_subscription_id'])) {
            throw new \DomainException('Não há assinatura recorrente no cartão para cancelar.');
        }

        $this->mp->cancelarAssinatura((string) $estado['gateway_subscription_id']);
        $this->db->update('platform_establishment_billing', [
            'mp_status' => 'cancelled',
            'status_assinatura' => 'CANCELED',
            'atualizado_em' => date('Y-m-d H:i:s'),
        ], ['estabelecimento_id' => $tenant]);
    }

    /** Gera a fatura do mês e a cobrança PIX correspondente. */
    public function criarFaturaPix(int $tenant, string $email): array
    {
        $estado = $this->estado($tenant);
        if ($estado === null || $estado['plano_id'] === null) {
            throw new \DomainException('Escolha um plano antes de gerar o PIX.');
        }
        $valor = (float) $estado['plano_valor'];

        $this->db->insert('platform_invoice', [
            'estabelecimento_id' => $tenant,
            'referencia' => 'Mensalidade '.$estado['plano_nome'].' '.date('m/Y'),
            'valor' => number_format($valor, 2, '.', ''),
            'vencimento_em' => (new \DateTimeImmutable('+3 days'))->format('Y-m-d'),
            'status' => 'OPEN',
            'criado_em' => date('Y-m-d H:i:s'),
        ]);
        $faturaId = (int) $this->db->lastInsertId();

        $pagamento = $this->mp->criarPix(
            $valor,
            'Mensalidade AG Gestão Comercial — '.$estado['plano_nome'],
            $email,
            'estab:'.$tenant.':fatura:'.$faturaId,
            $this->appUrl.'/webhooks/mercadopago',
            'fatura-'.$faturaId
        );

        $this->db->update('platform_invoice', ['gateway_invoice_id' => (string) $pagamento['id']], ['id' => $faturaId]);

        return ['fatura' => $faturaId, 'pagamento' => $pagamento];
    }

    /** Estado atual de uma fatura PIX, consultado no Mercado Pago. */
    public function consultarFatura(int $tenant, int $faturaId): array
    {
        $fatura = $this->db->fetchAssociative(
            'SELECT * FROM platform_invoice WHERE id = ? AND estabelecimento_id = ?',
            [$faturaId, $tenant]
        );
        if (!$fatura) {
            throw new \DomainException('Fatura não encontrada.');
        }
        if ($fatura['status'] === 'PAID' || empty($fatura['gateway_invoice_id'])) {
            return ['fatura' => $fatura, 'pagamento' => null];
        }

        $pagamento = $this->mp->obterPagamento((string) $fatura['gateway_invoice_id']);
        if (($pagamento['status'] ?? '') === 'approved') {
            $this->registrarPagamentoAprovado($tenant, (string) $pagamento['id'], (float) $pagamento['transaction_amount'], (int) $faturaId, new \DateTimeImmutable((string) ($pagamento['date_approved'] ?? 'now')));
            $fatura['status'] = 'PAID';
        }

        return ['fatura' => $fatura, 'pagamento' => $pagamento];
    }

    /**
     * Aplica um pagamento aprovado. Idempotente: o mesmo pagamento não estende o período duas vezes.
     *
     * @return bool true quando o pagamento mudou o estado da fatura
     */
    public function registrarPagamentoAprovado(int $tenant, string $pagamentoId, float $valor, ?int $faturaId, \DateTimeImmutable $pagoEm): bool
    {
        $existente = $this->db->fetchAssociative('SELECT id, status FROM platform_invoice WHERE gateway_invoice_id = ?', [$pagamentoId]);
        if ($existente) {
            if ($existente['status'] === 'PAID') {
                return false;
            }
            $this->db->update('platform_invoice', ['status' => 'PAID', 'pago_em' => $pagoEm->format('Y-m-d H:i:s')], ['id' => $existente['id']]);
        } elseif ($faturaId !== null) {
            $this->db->update('platform_invoice', [
                'status' => 'PAID', 'pago_em' => $pagoEm->format('Y-m-d H:i:s'), 'gateway_invoice_id' => $pagamentoId,
            ], ['id' => $faturaId, 'estabelecimento_id' => $tenant]);
        } else {
            $this->db->insert('platform_invoice', [
                'estabelecimento_id' => $tenant,
                'referencia' => 'Cobrança recorrente '.$pagoEm->format('m/Y'),
                'valor' => number_format($valor, 2, '.', ''),
                'vencimento_em' => $pagoEm->format('Y-m-d'),
                'status' => 'PAID',
                'gateway_invoice_id' => $pagamentoId,
                'pago_em' => $pagoEm->format('Y-m-d H:i:s'),
                'criado_em' => date('Y-m-d H:i:s'),
            ]);
        }

        $estado = $this->estado($tenant);
        $novoFim = PeriodoAssinatura::apos($estado['periodo_ate'] ?? null, $pagoEm);
        $this->db->update('platform_establishment_billing', [
            'status_assinatura' => 'ACTIVE',
            'periodo_ate' => $novoFim,
            'atualizado_em' => date('Y-m-d H:i:s'),
        ], ['estabelecimento_id' => $tenant]);
        $this->db->update('estabelecimento', ['status_acesso' => 'ACTIVE'], ['id' => $tenant]);

        $this->logger->info('Assinatura: pagamento aprovado.', ['estabelecimento' => $tenant, 'pagamento' => $pagamentoId, 'periodo_ate' => $novoFim]);

        return true;
    }

    /** Sincroniza o status da assinatura recorrente no cartão (notificação subscription_preapproval). */
    public function sincronizarCartao(string $preapprovalId): void
    {
        $assinatura = $this->mp->obterAssinatura($preapprovalId);
        $tenant = $this->tenantDaReferencia((string) ($assinatura['external_reference'] ?? ''));
        if ($tenant === null) {
            return;
        }

        $status = (string) ($assinatura['status'] ?? '');
        $dados = ['mp_status' => $status, 'atualizado_em' => date('Y-m-d H:i:s')];
        if ($status === 'cancelled') {
            $dados['status_assinatura'] = 'CANCELED';
        }
        $this->db->update('platform_establishment_billing', $dados, ['estabelecimento_id' => $tenant]);
    }

    /** Tenant a partir de referência "estab:{id}" ou "estab:{id}:fatura:{n}". */
    public function tenantDaReferencia(string $referencia): ?int
    {
        return preg_match('/^estab:(\d+)/', $referencia, $m) ? (int) $m[1] : null;
    }

    /**
     * Varredura diária: período vencido além da tolerância suspende o acesso;
     * vencido dentro da tolerância fica PAST_DUE. Faturas abertas vencidas viram OVERDUE.
     *
     * @return array{suspensos: int, atrasados: int, faturas: int}
     */
    public function verificarVencimentos(): array
    {
        $hoje = new \DateTimeImmutable('today');
        $suspensos = 0;
        $atrasados = 0;

        $linhas = $this->db->fetchAllAssociative(
            "SELECT estabelecimento_id, status_assinatura, trial_ate, periodo_ate
             FROM platform_establishment_billing
             WHERE status_assinatura IN ('TRIAL', 'ACTIVE', 'PAST_DUE', 'CANCELED')"
        );
        foreach ($linhas as $linha) {
            $fim = $linha['status_assinatura'] === 'TRIAL' ? $linha['trial_ate'] : $linha['periodo_ate'];
            $dias = PeriodoAssinatura::diasRestantes($fim, $hoje);
            if ($dias === null) {
                continue; // cobrança legada sem data: não é alterada automaticamente
            }
            $tenant = (int) $linha['estabelecimento_id'];
            if ($dias < -$this->toleranciaDias) {
                $this->suspender($tenant);
                $suspensos++;
            } elseif ($dias < 0 && $linha['status_assinatura'] !== 'PAST_DUE') {
                $this->db->update('platform_establishment_billing', ['status_assinatura' => 'PAST_DUE'], ['estabelecimento_id' => $tenant]);
                $atrasados++;
            }
        }

        $faturas = $this->db->executeStatement(
            "UPDATE platform_invoice SET status = 'OVERDUE' WHERE status = 'OPEN' AND vencimento_em < ?",
            [$hoje->format('Y-m-d')]
        );

        return ['suspensos' => $suspensos, 'atrasados' => $atrasados, 'faturas' => $faturas];
    }

    public function suspender(int $tenant): void
    {
        $this->db->update('platform_establishment_billing', ['status_assinatura' => 'SUSPENDED', 'atualizado_em' => date('Y-m-d H:i:s')], ['estabelecimento_id' => $tenant]);
        $this->db->update('estabelecimento', ['status_acesso' => 'SUSPENDED'], ['id' => $tenant]);
        $this->logger->warning('Assinatura: acesso suspenso por vencimento.', ['estabelecimento' => $tenant]);
    }
}
