<?php
declare(strict_types=1);

namespace App\Module\Product\Service;

use Doctrine\DBAL\Connection;

/**
 * Movimentação de estoque. Não havia serviço de estoque no projeto: este é o ponto único de baixa e estorno.
 * Deve ser chamado dentro de uma transação já aberta pelo chamador, para que a operação seja atômica.
 */
final class EstoqueService
{
    public function __construct(private readonly Connection $db) {}

    /** Baixa a quantidade do produto. Lança DomainException se não houver saldo. */
    public function baixar(int $tenant, int $produtoId, string $quantidade, string $tipo, ?string $origemTipo, ?int $origemId, int $usuarioId): void
    {
        $this->movimentar($tenant, $produtoId, '-'.$quantidade, $tipo, $origemTipo, $origemId, $usuarioId, true);
    }

    /** Devolve a quantidade ao estoque (estorno). */
    public function estornar(int $tenant, int $produtoId, string $quantidade, string $tipo, ?string $origemTipo, ?int $origemId, int $usuarioId): void
    {
        $this->movimentar($tenant, $produtoId, $quantidade, $tipo, $origemTipo, $origemId, $usuarioId, false);
    }

    private function movimentar(int $tenant, int $produtoId, string $delta, string $tipo, ?string $origemTipo, ?int $origemId, int $usuarioId, bool $exigeSaldo): void
    {
        $saldo = $this->db->fetchOne(
            'SELECT estoque FROM produto WHERE id = ? AND estabelecimento_id = ? FOR UPDATE',
            [$produtoId, $tenant]
        );
        if ($saldo === false) {
            throw new \DomainException('Produto não encontrado neste estabelecimento.');
        }

        $anterior = (float) $saldo;
        $posterior = round($anterior + (float) $delta, 3);
        if ($exigeSaldo && $posterior < 0) {
            throw new \DomainException(sprintf('Estoque insuficiente: saldo disponível é %s.', number_format($anterior, 3, ',', '.')));
        }

        $this->db->executeStatement(
            'UPDATE produto SET estoque = ? WHERE id = ? AND estabelecimento_id = ?',
            [number_format($posterior, 3, '.', ''), $produtoId, $tenant]
        );
        $this->db->insert('estoque_movimentacao', [
            'estabelecimento_id' => $tenant,
            'produto_id' => $produtoId,
            'tipo' => $tipo,
            'quantidade' => number_format(abs((float) $delta), 3, '.', ''),
            'saldo_anterior' => number_format($anterior, 3, '.', ''),
            'saldo_posterior' => number_format($posterior, 3, '.', ''),
            'origem_tipo' => $origemTipo,
            'origem_id' => $origemId,
            'usuario_id' => $usuarioId,
            'criado_em' => date('Y-m-d H:i:s'),
        ]);
    }
}
