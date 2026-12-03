<?php
namespace App\Module\Fiscal\Service;

use App\Module\Fiscal\Contract\FiscalProviderInterface;
use App\Module\Sales\Entity\Sale;

final class DraftXmlProvider implements FiscalProviderInterface
{
    public function emitir(Sale $sale): array
    {
        $xml = new \DOMDocument('1.0', 'UTF-8');
        $root = $xml->createElement('rascunhoFiscal');
        $root->setAttribute('status', 'NAO_AUTORIZADO');
        $root->setAttribute('ambiente', 'DEMONSTRACAO');
        $root->appendChild($xml->createElement('venda', $sale->getNumero()));
        $root->appendChild($xml->createElement('total', $sale->getTotal()));
        $xml->appendChild($root);
        return ['status' => 'RASCUNHO', 'xml' => $xml->saveXML(), 'referencia' => 'DRAFT-'.$sale->getNumero()];
    }
    public function consultar(string $referencia): array
    {
        return ['referencia' => $referencia, 'status' => 'RASCUNHO', 'autorizado' => false];
    }
    public function obterXml(string $referencia): ?string { return null; }
}
