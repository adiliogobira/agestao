<?php
declare(strict_types=1);

namespace App\Module\Fiscal\Service;

final class DocumentoRules
{
    /** CNPJ com 14 dígitos e os dois dígitos verificadores conferidos. */
    public static function cnpjValido(string $valor): bool
    {
        if (!preg_match('/^\d{14}$/', $valor) || preg_match('/^(\d)\1{13}$/', $valor)) {
            return false;
        }
        $pesos1 = [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
        $pesos2 = [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
        $dv1 = self::digitoCnpj($valor, $pesos1);
        $dv2 = self::digitoCnpj($valor, $pesos2);

        return (int) $valor[12] === $dv1 && (int) $valor[13] === $dv2;
    }

    private static function digitoCnpj(string $cnpj, array $pesos): int
    {
        $soma = 0;
        foreach ($pesos as $i => $peso) {
            $soma += (int) $cnpj[$i] * $peso;
        }
        $resto = $soma % 11;

        return $resto < 2 ? 0 : 11 - $resto;
    }
}
