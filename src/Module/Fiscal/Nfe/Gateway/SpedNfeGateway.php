<?php
declare(strict_types=1);

namespace App\Module\Fiscal\Nfe\Gateway;

use App\Module\Fiscal\Nfe\Contract\NfeGatewayInterface;
use App\Module\Fiscal\Nfe\Dto\NfeRequest;
use App\Module\Fiscal\Nfe\Dto\NfeResult;
use App\Module\Fiscal\Nfe\Dto\NfeStatus;
use App\Module\Fiscal\Nfe\Service\SpedToolsFactory;
use NFePHP\NFe\Complements;
use NFePHP\NFe\Common\Standardize;

/**
 * Emissor local com a biblioteca sped-nfe: assina com o certificado A1 do estabelecimento
 * e envia direto à SEFAZ. O certificado é decifrado só durante cada operação.
 *
 * Envio síncrono (indSinc=1): uma nota por requisição, que é o que o PDV faz.
 * Códigos de status seguem o Manual de Integração da NF-e (100/150 autorizada; 101/135/155 cancelamento).
 */
final class SpedNfeGateway implements NfeGatewayInterface
{
    public function __construct(
        private readonly SpedToolsFactory $fabrica,
        private readonly SpedXmlMapper $mapper,
    ) {}

    public function emitir(NfeRequest $request): NfeResult
    {
        $ambiente = (int) $request->identificacao['ambiente'];
        $tools = $this->fabrica->criar($request->estabelecimentoId, $ambiente);

        $xml = $this->mapper->montar($request)->montaNFe();
        $assinado = $tools->signNFe($xml);

        $lote = substr(date('YmdHis').random_int(100, 999), 0, 15);
        $retorno = $tools->sefazEnviaLote([$assinado], $lote, 1);

        return $this->interpretarEnvio($assinado, $retorno);
    }

    public function consultar(int $tenant, int $ambiente, string $chave): NfeResult
    {
        $tools = $this->fabrica->criar($tenant, $ambiente);
        $std = (new Standardize())->toStd($tools->sefazConsultaChave($chave, $ambiente));

        $cStat = $this->caminho($std, 'cStat') ?? '';
        $motivo = $this->caminho($std, 'xMotivo') ?? '';

        return match ($cStat) {
            '100' => new NfeResult(NfeStatus::AUTORIZADA, $chave, $this->caminho($std, 'protNFe', 'infProt', 'nProt'), null, "100 - {$motivo}"),
            '101' => new NfeResult(NfeStatus::CANCELADA, $chave, null, null, "101 - {$motivo}"),
            // Códigos que não mudam a situação da nota: a consulta falhou, não a nota.
            default => NfeResult::erro("Consulta não conclusiva ({$cStat}): {$motivo}"),
        };
    }

    public function cancelar(int $tenant, int $ambiente, string $chave, string $protocolo, string $justificativa): NfeResult
    {
        $tools = $this->fabrica->criar($tenant, $ambiente);
        $std = (new Standardize())->toStd($tools->sefazCancela($chave, $justificativa, $protocolo));

        $cStat = $this->caminho($std, 'retEvento', 'infEvento', 'cStat') ?? $this->caminho($std, 'infEvento', 'cStat') ?? $this->caminho($std, 'cStat') ?? '';
        $motivo = $this->caminho($std, 'retEvento', 'infEvento', 'xMotivo') ?? $this->caminho($std, 'infEvento', 'xMotivo') ?? $this->caminho($std, 'xMotivo') ?? '';

        if (in_array($cStat, ['135', '155'], true)) {
            return new NfeResult(NfeStatus::CANCELADA, $chave, $protocolo, null, "{$cStat} - {$motivo}");
        }

        // Cancelamento recusado não muda o status da nota: o service mantém AUTORIZADA e mostra a mensagem.
        return NfeResult::erro("Cancelamento não aceito ({$cStat}): {$motivo}");
    }

    private function interpretarEnvio(string $assinado, string $retorno): NfeResult
    {
        $std = (new Standardize())->toStd($retorno);

        $cStatProt = $this->caminho($std, 'protNFe', 'infProt', 'cStat');
        if ($cStatProt !== null) {
            $motivo = $this->caminho($std, 'protNFe', 'infProt', 'xMotivo') ?? '';
            $chave = $this->caminho($std, 'protNFe', 'infProt', 'chNFe');
            $protocolo = $this->caminho($std, 'protNFe', 'infProt', 'nProt');

            if (in_array($cStatProt, ['100', '150'], true)) {
                return new NfeResult(NfeStatus::AUTORIZADA, $chave, $protocolo, Complements::toAuthorize($assinado, $retorno), "{$cStatProt} - {$motivo}");
            }

            return new NfeResult(NfeStatus::REJEITADA, $chave, null, null, "{$cStatProt} - {$motivo}");
        }

        $cStatLote = $this->caminho($std, 'cStat') ?? '';
        $motivoLote = $this->caminho($std, 'xMotivo') ?? '';

        if (in_array($cStatLote, ['108', '109'], true)) {
            return new NfeResult(NfeStatus::EM_PROCESSAMENTO, null, null, null, "SEFAZ indisponível ({$cStatLote}). A nota ficou pendente.");
        }

        $recibo = $this->caminho($std, 'infRec', 'nRec');
        if ($recibo !== null) {
            return new NfeResult(NfeStatus::EM_PROCESSAMENTO, null, null, null, "Lote recebido, aguardando processamento. Recibo {$recibo}.");
        }

        return new NfeResult(NfeStatus::REJEITADA, null, null, null, "{$cStatLote} - {$motivoLote}");
    }

    /** Lê um caminho de propriedades do stdClass devolvido pelo Standardize; null se não existir. */
    private function caminho(object $std, string ...$partes): ?string
    {
        $atual = $std;
        foreach ($partes as $parte) {
            if (!is_object($atual) || !isset($atual->{$parte})) {
                return null;
            }
            $atual = $atual->{$parte};
        }

        return is_scalar($atual) ? (string) $atual : null;
    }
}
