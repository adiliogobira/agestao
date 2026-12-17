<?php
declare(strict_types=1);

namespace App\Module\Fiscal\Nfe\Gateway;

use App\Module\Fiscal\Nfe\Contract\NfeGatewayInterface;
use App\Module\Fiscal\Nfe\Dto\NfeRequest;
use App\Module\Fiscal\Nfe\Dto\NfeResult;
use App\Module\Fiscal\Nfe\Dto\NfeStatus;

/**
 * Driver de desenvolvimento e homologação de interface: não envia nada à SEFAZ.
 * Gera um XML de conferência e marca a nota como SIMULADA, nunca como AUTORIZADA.
 */
final class SimulacaoGateway implements NfeGatewayInterface
{
    public function emitir(NfeRequest $request): NfeResult
    {
        $doc = new \DOMDocument('1.0', 'UTF-8');
        $doc->formatOutput = true;
        $raiz = $doc->createElement('simulacaoNfe');
        $raiz->setAttribute('status', 'SIMULADA');
        $doc->appendChild($raiz);

        $raiz->appendChild($doc->createElement('numero', (string) ($request->identificacao['numero'] ?? '')));
        $raiz->appendChild($doc->createElement('serie', (string) ($request->identificacao['serie'] ?? '')));
        $raiz->appendChild($doc->createElement('total', $request->totais['total'] ?? '0.00'));
        $raiz->appendChild($doc->createElement('itens', (string) count($request->itens)));

        return new NfeResult(
            NfeStatus::SIMULADA,
            null,
            null,
            $doc->saveXML() ?: null,
            'Modo simulação: nenhuma nota foi enviada à SEFAZ. Defina NFE_DRIVER=http para emitir de verdade.'
        );
    }

    public function consultar(int $tenant, int $ambiente, string $chave): NfeResult
    {
        return new NfeResult(NfeStatus::SIMULADA, $chave, null, null, 'Modo simulação: não há consulta à SEFAZ.');
    }

    public function cancelar(int $tenant, int $ambiente, string $chave, string $protocolo, string $justificativa): NfeResult
    {
        return NfeResult::erro('Notas simuladas não podem ser canceladas, pois nunca foram autorizadas.');
    }
}
