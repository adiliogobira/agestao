<?php
declare(strict_types=1);

namespace App\Module\Fiscal\Service;

/**
 * Regras fiscais compartilhadas por produtos e pela tabela de NCM.
 * As listas cobrem as situações usadas no comércio geral e em medicamentos.
 */
final class TributacaoRules
{
    public const UNIDADES = ['UN', 'CX', 'KG', 'G', 'L', 'ML', 'M', 'M2', 'M3', 'PC', 'PCT', 'FR', 'CPR', 'AMP', 'CART', 'DZ', 'GL', 'PAR', 'ROLO', 'SC', 'CJ'];

    public const ORIGENS = [
        0 => '0 — Nacional',
        1 => '1 — Estrangeira (importação direta)',
        2 => '2 — Estrangeira (adquirida no mercado interno)',
        3 => '3 — Nacional, conteúdo importado acima de 40%',
        4 => '4 — Nacional, produção conforme processos básicos',
        5 => '5 — Nacional, conteúdo importado até 40%',
        6 => '6 — Estrangeira (importação direta, sem similar)',
        7 => '7 — Estrangeira (mercado interno, sem similar)',
        8 => '8 — Nacional, conteúdo importado acima de 70%',
    ];

    public const SITUACAO_ICMS_REGIME_NORMAL = [
        '00' => 'CST 00 — Tributada integralmente',
        '10' => 'CST 10 — Tributada com cobrança de ST',
        '20' => 'CST 20 — Com redução de base de cálculo',
        '30' => 'CST 30 — Isenta ou não tributada, com ST',
        '40' => 'CST 40 — Isenta',
        '41' => 'CST 41 — Não tributada',
        '50' => 'CST 50 — Suspensão',
        '51' => 'CST 51 — Diferimento',
        '60' => 'CST 60 — ICMS cobrado anteriormente por ST',
        '70' => 'CST 70 — Com redução de base e cobrança de ST',
        '90' => 'CST 90 — Outras',
    ];

    public const SITUACAO_ICMS_SIMPLES = [
        '101' => 'CSOSN 101 — Tributada com permissão de crédito',
        '102' => 'CSOSN 102 — Tributada sem permissão de crédito',
        '103' => 'CSOSN 103 — Isenta, com faixa de receita',
        '201' => 'CSOSN 201 — Tributada com crédito e ST',
        '202' => 'CSOSN 202 — Tributada sem crédito e com ST',
        '203' => 'CSOSN 203 — Isenta, com ST',
        '300' => 'CSOSN 300 — Imune',
        '400' => 'CSOSN 400 — Não tributada',
        '500' => 'CSOSN 500 — ICMS cobrado anteriormente por ST',
        '900' => 'CSOSN 900 — Outras',
    ];

    /** Situações sem incidência de ICMS: a alíquota precisa ser zero. */
    public const SITUACAO_SEM_ICMS = ['30', '40', '41', '50', '103', '203', '300', '400'];

    public const CST_IPI = [
        '00' => '00 — Entrada com recuperação de crédito',
        '01' => '01 — Entrada tributada com alíquota zero',
        '49' => '49 — Outras entradas',
        '50' => '50 — Saída tributada',
        '51' => '51 — Saída tributável com alíquota zero',
        '52' => '52 — Saída isenta',
        '53' => '53 — Saída não tributada',
        '54' => '54 — Saída imune',
        '55' => '55 — Saída com suspensão',
        '99' => '99 — Outras saídas',
    ];

    public const CST_PIS_COFINS = [
        '01' => '01 — Operação tributável (alíquota básica)',
        '04' => '04 — Operação tributável (monofásica, alíquota zero)',
        '06' => '06 — Operação tributável (alíquota zero)',
        '07' => '07 — Operação isenta da contribuição',
        '08' => '08 — Operação sem incidência da contribuição',
        '09' => '09 — Operação com suspensão da contribuição',
        '49' => '49 — Outras operações de saída',
        '99' => '99 — Outras operações',
    ];

    /** @return array<string, array<string, string>> */
    public static function situacoesAgrupadas(): array
    {
        return [
            'Regime normal (CST)' => self::SITUACAO_ICMS_REGIME_NORMAL,
            'Simples Nacional (CSOSN)' => self::SITUACAO_ICMS_SIMPLES,
        ];
    }

    public static function situacaoValida(string $codigo): bool
    {
        return $codigo !== ''
            && (array_key_exists($codigo, self::SITUACAO_ICMS_REGIME_NORMAL)
                || array_key_exists($codigo, self::SITUACAO_ICMS_SIMPLES));
    }

    public static function semIcms(string $codigo): bool
    {
        return in_array($codigo, self::SITUACAO_SEM_ICMS, true);
    }

    public static function origemValida(string $valor): bool
    {
        return ctype_digit($valor) && array_key_exists((int) $valor, self::ORIGENS);
    }

    public static function unidadeValida(string $valor): bool
    {
        return in_array($valor, self::UNIDADES, true);
    }

    public static function cstIpiValido(string $valor): bool
    {
        return array_key_exists($valor, self::CST_IPI);
    }

    public static function cstPisCofinsValido(string $valor): bool
    {
        return array_key_exists($valor, self::CST_PIS_COFINS);
    }

    public static function ncmValido(string $valor): bool
    {
        return (bool) preg_match('/^\d{8}$/', $valor);
    }

    public static function cfopValido(string $valor): bool
    {
        return (bool) preg_match('/^\d{4}$/', $valor);
    }

    public static function cestValido(string $valor): bool
    {
        return (bool) preg_match('/^\d{7}$/', $valor);
    }

    public static function anvisaValido(string $valor): bool
    {
        return (bool) preg_match('/^\d{13}$/', $valor);
    }

    /** Alíquota em percentual: de 0 a 100, com até 4 casas decimais. */
    public static function aliquotaValida(string $valor): bool
    {
        return (bool) preg_match('/^\d{1,3}(\.\d{1,4})?$/', $valor) && (float) $valor <= 100;
    }

    /** GTIN/EAN (8, 12, 13 ou 14 dígitos) com dígito verificador conferido. */
    public static function gtinValido(string $valor): bool
    {
        if (!preg_match('/^(\d{8}|\d{12}|\d{13}|\d{14})$/', $valor)) {
            return false;
        }
        $corpo = substr($valor, 0, -1);
        $digitoInformado = (int) substr($valor, -1);
        $n = strlen($corpo);
        $soma = 0;
        for ($i = 0; $i < $n; $i++) {
            $soma += (int) $corpo[$n - 1 - $i] * ($i % 2 === 0 ? 3 : 1);
        }

        return (10 - ($soma % 10)) % 10 === $digitoInformado;
    }
}
