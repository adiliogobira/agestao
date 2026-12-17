<?php
declare(strict_types=1);

namespace App\Module\Fiscal\Nfe\Contract;

use App\Module\Fiscal\Nfe\Dto\NfeRequest;
use App\Module\Fiscal\Nfe\Dto\NfeResult;

/**
 * Contrato entre o sistema e o emissor de NF-e/NFC-e (biblioteca local ou provedor).
 *
 * Telas, venda e documento fiscal conversam só com esta interface.
 * tenant e ambiente vêm junto porque o driver precisa escolher o certificado e o webservice.
 */
interface NfeGatewayInterface
{
    /** Envia o pedido e devolve o resultado (autorizada, rejeitada, em processamento ou erro). */
    public function emitir(NfeRequest $request): NfeResult;

    /** Consulta a situação de uma nota pela chave de acesso de 44 dígitos. */
    public function consultar(int $tenant, int $ambiente, string $chave): NfeResult;

    /** Cancela uma nota autorizada. A justificativa precisa de no mínimo 15 caracteres. */
    public function cancelar(int $tenant, int $ambiente, string $chave, string $protocolo, string $justificativa): NfeResult;
}
