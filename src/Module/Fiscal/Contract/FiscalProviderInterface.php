<?php
namespace App\Module\Fiscal\Contract;

use App\Module\Sales\Entity\Sale;

interface FiscalProviderInterface
{
    /** Retorna identificador e caminho do XML de rascunho ou documento submetido. */
    public function emitir(Sale $sale): array;
    public function consultar(string $referencia): array;
    public function obterXml(string $referencia): ?string;
}
