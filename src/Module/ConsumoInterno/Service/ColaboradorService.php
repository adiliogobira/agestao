<?php
declare(strict_types=1);

namespace App\Module\ConsumoInterno\Service;

use Doctrine\DBAL\Connection;

/** Colaboradores do consumo interno. Não são usuários do sistema e não exigem cadastro de RH. */
final class ColaboradorService
{
    public function __construct(private readonly Connection $db) {}

    /** Localiza o colaborador pelo nome (sem diferenciar maiúsculas) ou cadastra na primeira retirada. */
    public function obterOuCriar(int $tenant, string $nome): int
    {
        $nome = $this->normalizar($nome);
        $this->validarNome($nome);

        $id = $this->db->fetchOne(
            'SELECT id FROM colaborador_consumo WHERE estabelecimento_id = ? AND nome = ?',
            [$tenant, $nome]
        );
        if ($id !== false) {
            return (int) $id;
        }

        $agora = date('Y-m-d H:i:s');
        $this->db->insert('colaborador_consumo', [
            'estabelecimento_id' => $tenant,
            'nome' => $nome,
            'ativo' => 1,
            'data_cadastro' => $agora,
            'data_atualizacao' => $agora,
        ]);

        return (int) $this->db->lastInsertId();
    }

    /** Colaborador ativo do estabelecimento; null se não existir ou estiver desativado. */
    public function ativo(int $tenant, int $id): ?array
    {
        $linha = $this->db->fetchAssociative(
            'SELECT * FROM colaborador_consumo WHERE id = ? AND estabelecimento_id = ? AND ativo = 1',
            [$id, $tenant]
        );

        return $linha ?: null;
    }

    public function listar(int $tenant, bool $incluirInativos = true): array
    {
        return $this->db->fetchAllAssociative(
            'SELECT * FROM colaborador_consumo WHERE estabelecimento_id = ?' . ($incluirInativos ? '' : ' AND ativo = 1') . ' ORDER BY nome',
            [$tenant]
        );
    }

    /** Desativa ou reativa. O histórico de consumo é preservado. */
    public function alterarSituacao(int $tenant, int $id, bool $ativo): void
    {
        $afetados = $this->db->update('colaborador_consumo', [
            'ativo' => $ativo ? 1 : 0,
            'data_atualizacao' => date('Y-m-d H:i:s'),
        ], ['id' => $id, 'estabelecimento_id' => $tenant]);
        if ($afetados === 0) {
            throw new \DomainException('Colaborador não encontrado neste estabelecimento.');
        }
    }

    private function normalizar(string $nome): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $nome));
    }

    private function validarNome(string $nome): void
    {
        if (mb_strlen($nome) < 2 || mb_strlen($nome) > 120) {
            throw new \DomainException('Informe o nome do colaborador (entre 2 e 120 caracteres).');
        }
    }
}
