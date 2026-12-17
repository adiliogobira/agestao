<?php
declare(strict_types=1);

namespace App\Module\ConsumoInterno\Service;

use Doctrine\DBAL\Connection;

/** Configuração do consumo interno do estabelecimento (habilitado, política e desconto padrão). */
final class ConsumoConfig
{
    public function __construct(private readonly Connection $db) {}

    /** @return array{habilitado: bool, politica: int, desconto_bp: int} desconto em pontos-base (5% = 500) */
    public function obter(int $tenant): array
    {
        $linha = $this->db->fetchAssociative(
            'SELECT consumo_interno_habilitado, consumo_politica, consumo_desconto_percentual
             FROM estabelecimento_configuracao WHERE estabelecimento_id = ?',
            [$tenant]
        );
        if ($linha === false) {
            return ['habilitado' => false, 'politica' => 1, 'desconto_bp' => 0];
        }

        return [
            'habilitado' => (bool) $linha['consumo_interno_habilitado'],
            'politica' => (int) $linha['consumo_politica'],
            'desconto_bp' => (int) round((float) $linha['consumo_desconto_percentual'] * 100),
        ];
    }

    public function habilitado(int $tenant): bool
    {
        return $this->obter($tenant)['habilitado'];
    }
}
