<?php
declare(strict_types=1);

namespace App\Module\Fiscal\Nfe\Service;

/**
 * Qual documento emitir para uma venda do PDV. Entrega só existe em NF-e (a NFC-e não aceita entrega),
 * então vendas com entrega sempre viram NF-e; as de balcão seguem a configuração do estabelecimento.
 */
final class ModeloNotaPdv
{
    public static function modelo(bool $entrega, int $configurado): int
    {
        if ($entrega) {
            return 55;
        }

        return $configurado === 55 ? 55 : 65;
    }
}
