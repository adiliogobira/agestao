<?php
declare(strict_types=1);

namespace App\Module\Platform\Billing\Gate;

/**
 * Marca uma classe de controller ou uma ação como dependente de um recurso do plano.
 * O PlanoRecursoSubscriber bloqueia a rota quando o plano do estabelecimento não inclui o recurso.
 */
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final class PlanoRecurso
{
    public function __construct(public readonly string $codigo) {}
}
