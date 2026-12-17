<?php
declare(strict_types=1);

namespace App\Module\Platform\Billing;

/**
 * Catálogo fixo de recursos que podem estar incluídos em um plano.
 * Cada plano guarda apenas os códigos que inclui (tabela plano_recurso).
 */
final class RecursoPlano
{
    public const GRUPOS = [
        'Vendas (PDV)' => [
            'pdv' => 'PDV para balcão e entrega',
            'pdv_pagamento_multiplo' => 'Pagamento dividido em mais de uma forma',
        ],
        'Estoque' => [
            'produtos' => 'Cadastro de produtos com código de barras',
            'estoque' => 'Controle de estoque',
            'categorias' => 'Categorias de produtos',
        ],
        'Clientes' => [
            'clientes' => 'Cadastro de clientes',
            'cliente_entrega' => 'Entrega no endereço do cliente',
            'nota_email' => 'Opção de nota fiscal por e-mail',
        ],
        'Fiscal' => [
            'nfe' => 'Emissão de NF-e',
            'nfce' => 'Emissão de NFC-e',
            'ncm' => 'Tabela de NCM e alíquotas por estabelecimento',
        ],
        'Relatórios' => [
            'rel_vendas' => 'Relatório de vendas por cliente e por dia',
            'rel_caixa' => 'Livro caixa',
        ],
        'Suporte' => [
            'suporte_prioritario' => 'Suporte prioritário',
        ],
    ];

    /** @return list<string> */
    public static function codigos(): array
    {
        $codigos = [];
        foreach (self::GRUPOS as $recursos) {
            $codigos = array_merge($codigos, array_keys($recursos));
        }

        return $codigos;
    }

    public static function rotulo(string $codigo): string
    {
        foreach (self::GRUPOS as $recursos) {
            if (isset($recursos[$codigo])) {
                return $recursos[$codigo];
            }
        }

        return $codigo;
    }

    public static function existe(string $codigo): bool
    {
        return in_array($codigo, self::codigos(), true);
    }
}
