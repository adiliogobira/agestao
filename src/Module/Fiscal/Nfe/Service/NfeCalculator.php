<?php
declare(strict_types=1);

namespace App\Module\Fiscal\Nfe\Service;

/**
 * Cálculos monetários em centavos inteiros, sem ponto flutuante.
 * Sem dependências de banco: testável isoladamente.
 */
final class NfeCalculator
{
    /**
     * Distribui o desconto da venda proporcionalmente entre os itens.
     * O último item absorve a diferença de arredondamento, então a soma é sempre exata.
     *
     * @param list<int> $brutosCentavos
     * @return list<int>
     */
    public static function ratearDesconto(array $brutosCentavos, int $descontoCentavos): array
    {
        $subtotal = array_sum($brutosCentavos);
        if ($brutosCentavos === [] || $descontoCentavos <= 0 || $subtotal <= 0) {
            return array_fill(0, count($brutosCentavos), 0);
        }

        $partes = [];
        $acumulado = 0;
        $ultimo = count($brutosCentavos) - 1;
        foreach ($brutosCentavos as $i => $bruto) {
            if ($i === $ultimo) {
                $parte = $descontoCentavos - $acumulado;
            } else {
                $parte = intdiv($descontoCentavos * $bruto, $subtotal);
                $acumulado += $parte;
            }
            $partes[] = $parte;
        }

        return $partes;
    }

    /** Valor do tributo = base × alíquota (%), arredondado ao centavo. */
    public static function imposto(int $baseCentavos, string $aliquotaPercentual): int
    {
        if ($baseCentavos <= 0 || (float) $aliquotaPercentual <= 0) {
            return 0;
        }

        return (int) round($baseCentavos * (float) $aliquotaPercentual / 100);
    }

    public static function reais(int $centavos): string
    {
        return number_format($centavos / 100, 2, '.', '');
    }

    public static function centavos(string $reais): int
    {
        return (int) round((float) $reais * 100);
    }
}
