<?php
declare(strict_types=1);

namespace App\Module\Fiscal\Nfe\Dto;

/**
 * Pedido de emissão já convertido para o modelo fiscal. Valores monetários são strings "0.00".
 */
final readonly class NfeRequest
{
    /**
     * @param array<string, mixed>       $identificacao ambiente, serie, numero, modelo (55 ou 65), natureza, data_emissao, identificador_local
     * @param array<string, mixed>       $emitente      cnpj, razao_social, inscricao_estadual, regime_tributario, endereco
     * @param array<string, mixed>|null  $destinatario  nome, tipo_documento (CPF|CNPJ), documento, email, endereco; null = consumidor não identificado
     * @param list<array<string, mixed>> $itens         numero, codigo, descricao, ean, ncm, cest, cfop, unidade, origem, quantidade,
     *                                                  valor_unitario, valor_bruto, desconto, valor_liquido, icms, ipi, pis, cofins
     * @param list<array<string, string>> $pagamentos   tipo (código tPag), valor
     * @param array<string, string>      $totais        produtos, desconto, icms_base, icms, ipi, pis, cofins, total
     * @param array<string, mixed>|null  $entrega       endereço de entrega (somente NF-e)
     */
    public function __construct(
        public array $identificacao,
        public array $emitente,
        public ?array $destinatario,
        public array $itens,
        public array $pagamentos,
        public array $totais,
        public ?array $entrega = null,
        public int $estabelecimentoId = 0,
    ) {}

    public function toArray(): array
    {
        return [
            'identificacao' => $this->identificacao,
            'emitente'      => $this->emitente,
            'destinatario'  => $this->destinatario,
            'itens'         => $this->itens,
            'pagamentos'    => $this->pagamentos,
            'totais'        => $this->totais,
            'entrega'       => $this->entrega,
        ];
    }
}
