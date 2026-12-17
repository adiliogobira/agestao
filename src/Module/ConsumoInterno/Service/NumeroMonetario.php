<?php
declare(strict_types=1);

namespace App\Module\ConsumoInterno\Service;

/** Conversão entre reais (string "12.34") e centavos inteiros. */
final class NumeroMonetario
{
    public static function centavos(string $reais): int
    {
        $limpo = str_replace(',', '.', trim($reais));
        if ($limpo === '' || !is_numeric($limpo)) {
            return 0;
        }

        return (int) round((float) $limpo * 100);
    }

    public static function reais(int $centavos): string
    {
        return number_format($centavos / 100, 2, '.', '');
    }

    public static function formatar(int $centavos): string
    {
        return 'R$ '.number_format($centavos / 100, 2, ',', '.');
    }
}
