<?php
declare(strict_types=1);

namespace App\Module\Fiscal\Nfe\Gateway;

use App\Module\Fiscal\Nfe\Contract\NfeGatewayInterface;
use App\Module\Fiscal\Nfe\Dto\NfeRequest;
use App\Module\Fiscal\Nfe\Dto\NfeResult;
use App\Module\Fiscal\Nfe\Dto\NfeStatus;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Driver REST genérico para um provedor de emissão de NF-e.
 *
 * Premissas do contrato HTTP (ajuste em um único lugar, o método interpretar(), se o provedor
 * usar outros nomes de campo):
 *   POST {base}/nfe                       corpo = NfeRequest::toArray()
 *   GET  {base}/nfe/{chave}
 *   POST {base}/nfe/{chave}/cancelamento  corpo = {protocolo, justificativa}
 * Resposta JSON com: status, chave, protocolo, xml (opcional), mensagem.
 */
final class HttpNfeGateway implements NfeGatewayInterface
{
    public function __construct(
        private readonly HttpClientInterface $http,
        private readonly string $baseUrl,
        private readonly string $token,
    ) {}

    public function emitir(NfeRequest $request): NfeResult
    {
        return $this->enviar('POST', '/nfe', $request->toArray());
    }

    public function consultar(int $tenant, int $ambiente, string $chave): NfeResult
    {
        return $this->enviar('GET', '/nfe/'.$chave);
    }

    public function cancelar(int $tenant, int $ambiente, string $chave, string $protocolo, string $justificativa): NfeResult
    {
        return $this->enviar('POST', '/nfe/'.$chave.'/cancelamento', [
            'protocolo'     => $protocolo,
            'justificativa' => $justificativa,
        ]);
    }

    private function enviar(string $metodo, string $caminho, ?array $corpo = null): NfeResult
    {
        if (trim($this->baseUrl) === '') {
            return NfeResult::erro('Integração de NF-e não configurada (NFE_API_BASE_URL).');
        }

        $opcoes = [
            'headers' => ['Authorization' => 'Bearer '.$this->token, 'Accept' => 'application/json'],
            'timeout' => 30,
        ];
        if ($corpo !== null) {
            $opcoes['json'] = $corpo;
        }

        try {
            $resposta = $this->http->request($metodo, rtrim($this->baseUrl, '/').$caminho, $opcoes);
            $codigo = $resposta->getStatusCode();
            $dados = $resposta->toArray(false);
        } catch (HttpExceptionInterface $e) {
            return NfeResult::erro('Falha de comunicação com o provedor de NF-e: '.$e->getMessage());
        }

        return $this->interpretar($codigo, $dados);
    }

    private function interpretar(int $codigo, array $dados): NfeResult
    {
        if (!isset($dados['status'])) {
            return NfeResult::erro(sprintf('Resposta inesperada do provedor (HTTP %d): %s', $codigo, $dados['mensagem'] ?? 'sem detalhes.'));
        }

        return new NfeResult(
            NfeStatus::doProvedor((string) $dados['status']),
            isset($dados['chave']) ? (string) $dados['chave'] : null,
            isset($dados['protocolo']) ? (string) $dados['protocolo'] : null,
            isset($dados['xml']) ? (string) $dados['xml'] : null,
            isset($dados['mensagem']) ? (string) $dados['mensagem'] : null,
        );
    }
}
