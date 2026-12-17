<?php
declare(strict_types=1);

namespace App\Module\Platform\Billing;

/** Regras de período da assinatura mensal. Sem dependências: testável isoladamente. */
final class PeriodoAssinatura
{
    /**
     * Novo fim de período após um pagamento: um mês a partir do que for mais tarde,
     * entre o fim atual (se ainda vigente) e a data do pagamento. Pagamento antecipado não perde dias.
     */
    public static function apos(?string $periodoAte, \DateTimeImmutable $pagoEm): string
    {
        $base = $pagoEm->setTime(0, 0);
        if ($periodoAte !== null && $periodoAte !== '') {
            $fimAtual = new \DateTimeImmutable($periodoAte);
            if ($fimAtual > $base) {
                $base = $fimAtual;
            }
        }

        return $base->modify('+1 month')->format('Y-m-d');
    }

    /** Dias restantes até o fim do período (negativo = vencido). */
    public static function diasRestantes(?string $fim, \DateTimeImmutable $hoje): ?int
    {
        if ($fim === null || $fim === '') {
            return null;
        }
        $diferenca = $hoje->setTime(0, 0)->diff(new \DateTimeImmutable($fim));

        return $diferenca->invert ? -$diferenca->days : $diferenca->days;
    }
}
