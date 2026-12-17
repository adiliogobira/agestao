<?php
declare(strict_types=1);

namespace App\Module\ConsumoInterno\Service;

/**
 * Regra de cobrança do consumo interno. Sem banco: valores em centavos inteiros.
 *
 *  1 Preço normal      : cobra o preço de venda; admite desconto manual por item.
 *  2 Preço especial    : desconto percentual do colaborador + desconto manual por item.
 *  3 Subsidiado        : devido zero; o valor inteiro vira subsídio do estabelecimento.
 *  4 Apenas registro   : devido zero, sem subsídio; apenas registra a retirada.
 *
 * O valor original é sempre preservado: o cálculo recebe o preço no momento da retirada
 * e nunca altera registros já gravados.
 */
final class PoliticaCobranca
{
    public const NORMAL = 1;
    public const ESPECIAL = 2;
    public const SUBSIDIADO = 3;
    public const SEM_COBRANCA_POLITICA = 4;

    public const SITUACOES = ['PENDENTE', 'PARCIALMENTE_PAGO', 'PAGO', 'SUBSIDIADO', 'SEM_COBRANCA'];

    /**
     * @return array{unitario: int, original: int, desconto: int, subsidio: int, devido: int, situacao: string}
     * @throws \DomainException quando o desconto manual não é permitido ou excede o valor
     */
    public static function calcular(int $politica, int $precoCentavos, int $qtdMilesimos, int $percentualBasisPontos = 0, int $descontoManualCentavos = 0): array
    {
        if (!in_array($politica, [1, 2, 3, 4], true)) {
            throw new \DomainException('Política de cobrança inválida.');
        }
        if ($precoCentavos < 0 || $qtdMilesimos <= 0) {
            throw new \DomainException('Preço e quantidade devem ser positivos.');
        }
        // Linha em centavos, arredondada: preço × quantidade (quantidade em milésimos).
        $original = intdiv($precoCentavos * $qtdMilesimos + 500, 1000);

        if (in_array($politica, [3, 4], true) && $descontoManualCentavos !== 0) {
            throw new \DomainException('Desconto manual não se aplica a esta política de cobrança.');
        }

        if ($politica === self::SUBSIDIADO) {
            return self::resultado($precoCentavos, $original, 0, $original, 0, 'SUBSIDIADO');
        }
        if ($politica === self::SEM_COBRANCA_POLITICA) {
            return self::resultado($precoCentavos, $original, 0, 0, 0, 'SEM_COBRANCA');
        }

        $descontoEspecial = $politica === self::ESPECIAL
            ? intdiv($original * $percentualBasisPontos + 5000, 10000)
            : 0;
        $desconto = $descontoEspecial + $descontoManualCentavos;
        if ($descontoManualCentavos < 0 || $desconto > $original) {
            throw new \DomainException('O desconto não pode ser negativo nem maior que o valor da retirada.');
        }

        $devido = $original - $desconto;
        $situacao = $devido > 0 ? 'PENDENTE' : 'SEM_COBRANCA';

        return self::resultado($precoCentavos - intdiv($desconto * 1000, $qtdMilesimos), $original, $desconto, 0, $devido, $situacao);
    }

    /** @return array{unitario: int, original: int, desconto: int, subsidio: int, devido: int, situacao: string} */
    private static function resultado(int $unitario, int $original, int $desconto, int $subsidio, int $devido, string $situacao): array
    {
        return ['unitario' => $unitario, 'original' => $original, 'desconto' => $desconto, 'subsidio' => $subsidio, 'devido' => $devido, 'situacao' => $situacao];
    }

    /** Situação do acerto após um pagamento parcial ou total. */
    public static function situacaoAposPagamento(int $devido, int $pagoTotal): string
    {
        if ($devido === 0) {
            return 'SEM_COBRANCA';
        }

        return $pagoTotal >= $devido ? 'PAGO' : ($pagoTotal > 0 ? 'PARCIALMENTE_PAGO' : 'PENDENTE');
    }
}
