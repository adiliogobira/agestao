<?php
declare(strict_types=1);

namespace App\Module\ConsumoInterno\Service;

use Doctrine\DBAL\Connection;

/** Consultas de relatório do consumo interno. Sempre filtradas pelo estabelecimento. */
final class ConsumoRelatorioService
{
    public function __construct(private readonly Connection $db) {}

    /**
     * Totais por colaborador no período. Consumos cancelados não entram.
     *
     * @return array{linhas: list<array<string, mixed>>, totais: array<string, int>}
     */
    public function consolidado(int $tenant, string $inicio, string $fim, ?int $colaboradorId = null, ?string $situacao = null): array
    {
        $where = ['c.estabelecimento_id = ?', 'c.cancelado_em IS NULL', 'DATE(v.criada_em) BETWEEN ? AND ?'];
        $params = [$tenant, $inicio, $fim];
        if ($colaboradorId !== null) {
            $where[] = 'c.colaborador_id = ?';
            $params[] = $colaboradorId;
        }
        if ($situacao !== null && $situacao !== '') {
            $where[] = 'c.situacao = ?';
            $params[] = $situacao;
        }

        $linhas = $this->db->fetchAllAssociative(
            'SELECT col.id, col.nome, COUNT(c.id) AS operacoes,
                    COALESCE(SUM((SELECT COALESCE(SUM(i.quantidade), 0) FROM venda_item i WHERE i.venda_id = c.venda_id)), 0) AS produtos,
                    COALESCE(SUM(c.valor_original), 0) AS original, COALESCE(SUM(c.desconto), 0) AS descontos,
                    COALESCE(SUM(c.subsidio), 0) AS subsidio, COALESCE(SUM(c.valor_devido), 0) AS devido,
                    COALESCE(SUM(c.valor_pago), 0) AS pago, COALESCE(SUM(c.saldo_pendente), 0) AS pendente
             FROM consumo_interno c
             JOIN colaborador_consumo col ON col.id = c.colaborador_id
             JOIN venda v ON v.id = c.venda_id
             WHERE '.implode(' AND ', $where).'
             GROUP BY col.id, col.nome ORDER BY col.nome',
            $params
        );

        $totais = ['operacoes' => 0, 'produtos' => 0, 'original' => 0, 'descontos' => 0, 'subsidio' => 0, 'devido' => 0, 'pago' => 0, 'pendente' => 0];
        foreach ($linhas as $l) {
            foreach ($totais as $k => $_) {
                $totais[$k] += $k === 'operacoes' ? (int) $l[$k] : NumeroMonetario::centavos((string) $l[$k]);
            }
        }
        // Quantidade de produtos é fracionária: mantida como número, não como centavos.
        $totais['produtos'] = (float) array_sum(array_column($linhas, 'produtos'));
        $totais['operacoes'] = (int) array_sum(array_column($linhas, 'operacoes'));

        return ['linhas' => $linhas, 'totais' => $totais];
    }

    /** Operações do período (para a listagem e para o detalhamento por colaborador). */
    public function operacoes(int $tenant, string $inicio, string $fim, ?int $colaboradorId = null, bool $incluirCancelados = false): array
    {
        $where = ['c.estabelecimento_id = ?', 'DATE(v.criada_em) BETWEEN ? AND ?'];
        $params = [$tenant, $inicio, $fim];
        if (!$incluirCancelados) {
            $where[] = 'c.cancelado_em IS NULL';
        }
        if ($colaboradorId !== null) {
            $where[] = 'c.colaborador_id = ?';
            $params[] = $colaboradorId;
        }

        return $this->db->fetchAllAssociative(
            'SELECT c.*, v.numero, v.criada_em, col.nome AS colaborador_nome,
                    (SELECT COALESCE(SUM(i.quantidade), 0) FROM venda_item i WHERE i.venda_id = c.venda_id) AS produtos
             FROM consumo_interno c
             JOIN venda v ON v.id = c.venda_id
             JOIN colaborador_consumo col ON col.id = c.colaborador_id
             WHERE '.implode(' AND ', $where).'
             ORDER BY v.criada_em DESC',
            $params
        );
    }
}
