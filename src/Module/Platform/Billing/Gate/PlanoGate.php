<?php
declare(strict_types=1);

namespace App\Module\Platform\Billing\Gate;

use Doctrine\DBAL\Connection;

/**
 * Decide o que o estabelecimento pode usar conforme o plano atribuído.
 *
 * - Sem registro de cobrança (estabelecimentos anteriores à cobrança): acesso total.
 * - Com cobrança mas sem plano escolhido: nada liberado. É o caso de cadastro novo que ainda não pagou.
 * - Com plano: somente os recursos marcados no plano.
 */
final class PlanoGate
{
    /** @var array<int, array{plano_id: ?int, limite: ?int, codigos: list<string>, existe: bool}> */
    private array $cache = [];

    public function __construct(private readonly Connection $db) {}

    public function permite(int $tenant, string $codigo): bool
    {
        $d = $this->dados($tenant);
        if (!$d['existe']) {
            return true;
        }

        return $d['plano_id'] !== null && in_array($codigo, $d['codigos'], true);
    }

    /** Limite de usuários do plano; null = ilimitado. */
    public function limiteUsuarios(int $tenant): ?int
    {
        return $this->dados($tenant)['limite'];
    }

    public function nomePlano(int $tenant): ?string
    {
        $id = $this->dados($tenant)['plano_id'];
        if ($id === null) {
            return null;
        }

        return $this->db->fetchOne('SELECT nome FROM plano WHERE id = ?', [$id]) ?: null;
    }

    /** @return array{plano_id: ?int, limite: ?int, codigos: list<string>, existe: bool} */
    private function dados(int $tenant): array
    {
        if (isset($this->cache[$tenant])) {
            return $this->cache[$tenant];
        }

        $linha = $this->db->fetchAssociative(
            'SELECT b.plano_id, p.limite_usuarios FROM platform_establishment_billing b
             LEFT JOIN plano p ON p.id = b.plano_id WHERE b.estabelecimento_id = ?',
            [$tenant]
        );

        if ($linha === false) {
            return $this->cache[$tenant] = ['plano_id' => null, 'limite' => null, 'codigos' => [], 'existe' => false];
        }

        $planoId = $linha['plano_id'] !== null ? (int) $linha['plano_id'] : null;
        $codigos = $planoId === null ? [] : array_column(
            $this->db->fetchAllAssociative('SELECT codigo FROM plano_recurso WHERE plano_id = ?', [$planoId]),
            'codigo'
        );

        return $this->cache[$tenant] = [
            'plano_id' => $planoId,
            'limite' => $linha['limite_usuarios'] !== null ? (int) $linha['limite_usuarios'] : null,
            'codigos' => $codigos,
            'existe' => true,
        ];
    }
}
