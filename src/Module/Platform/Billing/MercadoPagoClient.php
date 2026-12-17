<?php
declare(strict_types=1);

namespace App\Module\Platform\Billing;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Cliente da API do Mercado Pago: assinatura recorrente no cartão (preapproval) e cobrança PIX.
 * Documentação: https://www.mercadopago.com.br/developers
 */
final class MercadoPagoClient
{
    private const API = 'https://api.mercadopago.com';

    public function __construct(
        private readonly HttpClientInterface $http,
        #[Autowire('%mercadopago_access_token%')] private readonly string $token,
    ) {}

    /** Cria a assinatura mensal no cartão a partir do token gerado no checkout transparente. */
    public function criarAssinaturaCartao(array $corpo, string $idempotencia): array
    {
        return $this->requisitar('POST', '/preapproval', $corpo, $idempotencia);
    }

    public function obterAssinatura(string $id): array
    {
        return $this->requisitar('GET', '/preapproval/'.rawurlencode($id));
    }

    public function cancelarAssinatura(string $id): array
    {
        return $this->requisitar('PUT', '/preapproval/'.rawurlencode($id), ['status' => 'cancelled']);
    }

    /** Cobrança PIX de um mês. A resposta traz o QR Code (qr_code_base64) e o código copia-e-cola. */
    public function criarPix(float $valor, string $descricao, string $email, string $referencia, string $notificacaoUrl, string $idempotencia): array
    {
        return $this->requisitar('POST', '/v1/payments', [
            'transaction_amount' => round($valor, 2),
            'description' => $descricao,
            'payment_method_id' => 'pix',
            'payer' => ['email' => $email],
            'external_reference' => $referencia,
            'notification_url' => $notificacaoUrl,
            'date_of_expiration' => (new \DateTimeImmutable('+3 days'))->format('Y-m-d\TH:i:s.vP'),
        ], $idempotencia);
    }

    public function obterPagamento(string $id): array
    {
        return $this->requisitar('GET', '/v1/payments/'.rawurlencode($id));
    }

    /** @throws \RuntimeException quando a API recusa ou não responde */
    private function requisitar(string $metodo, string $caminho, ?array $corpo = null, ?string $idempotencia = null): array
    {
        if ($this->token === '') {
            throw new \RuntimeException('Mercado Pago não configurado (MERCADOPAGO_ACCESS_TOKEN).');
        }

        $cabecalhos = ['Authorization' => 'Bearer '.$this->token, 'Accept' => 'application/json'];
        if ($idempotencia !== null) {
            $cabecalhos['X-Idempotency-Key'] = $idempotencia;
        }
        $opcoes = ['headers' => $cabecalhos, 'timeout' => 30];
        if ($corpo !== null) {
            $opcoes['json'] = $corpo;
        }

        $resposta = $this->http->request($metodo, self::API.$caminho, $opcoes);
        $codigo = $resposta->getStatusCode();
        $dados = $resposta->toArray(false);
        if ($codigo >= 400) {
            $mensagem = (string) ($dados['message'] ?? $dados['error'] ?? 'erro desconhecido');
            throw new \RuntimeException(sprintf('Mercado Pago respondeu HTTP %d: %s', $codigo, $mensagem));
        }

        return $dados;
    }
}
