<?php
declare(strict_types=1);

namespace App\Module\Platform\Billing;

use Doctrine\DBAL\Connection;

/** Cadastro de planos da plataforma: dados, limite de usuários e recursos incluídos. */
final class PlanoService
{
    public function __construct(private readonly Connection $db) {}

    /** @return list<array<string, mixed>> todos os planos, com contagem de recursos e assinantes */
    public function listar(): array
    {
        return $this->db->fetchAllAssociative(
            'SELECT p.*,
                (SELECT COUNT(*) FROM plano_recurso r WHERE r.plano_id = p.id) AS total_recursos,
                (SELECT COUNT(*) FROM platform_establishment_billing b WHERE b.plano_id = p.id) AS assinantes
             FROM plano p ORDER BY p.ordem, p.valor_mensal'
        );
    }

    /** Todos os planos, com a lista de recursos de cada um (usado na comparação do admin). */
    public function todosComRecursos(): array
    {
        return $this->anexarRecursos($this->db->fetchAllAssociative(
            'SELECT p.*,
                (SELECT COUNT(*) FROM plano_recurso r WHERE r.plano_id = p.id) AS total_recursos,
                (SELECT COUNT(*) FROM platform_establishment_billing b WHERE b.plano_id = p.id) AS assinantes
             FROM plano p ORDER BY p.ordem, p.valor_mensal'
        ));
    }

    /** Planos ativos com a lista de códigos de recursos de cada um (usado na landing). */
    public function ativosComRecursos(): array
    {
        $planos = $this->db->fetchAllAssociative('SELECT * FROM plano WHERE ativo = 1 ORDER BY ordem, valor_mensal');

        return $this->anexarRecursos($planos);
    }

    /** @return array<string, mixed>|null */
    public function obter(int $id): ?array
    {
        $plano = $this->db->fetchAssociative('SELECT * FROM plano WHERE id = ?', [$id]);
        if (!$plano) {
            return null;
        }
        $plano['recursos'] = $this->recursosDe($id);

        return $plano;
    }

    /**
     * Valida os dados do formulário.
     *
     * @return array<string, string> erros por campo; vazio quando válido
     */
    public function validar(array $dados, ?int $id = null): array
    {
        $erros = [];
        if (mb_strlen($dados['nome']) < 2 || mb_strlen($dados['nome']) > 80) {
            $erros['nome'] = 'O nome deve ter entre 2 e 80 caracteres.';
        } elseif ($this->db->fetchOne('SELECT COUNT(*) FROM plano WHERE nome = ? AND id <> ?', [$dados['nome'], $id ?? 0]) > 0) {
            $erros['nome'] = 'Já existe um plano com esse nome.';
        }
        if (mb_strlen($dados['descricao']) > 500) {
            $erros['descricao'] = 'A descrição aceita até 500 caracteres.';
        }
        if (!preg_match('/^\d{1,8}(\.\d{1,2})?$/', $dados['valor'])) {
            $erros['valor'] = 'Informe o valor mensal (ex.: 99,90).';
        }
        if ($dados['ordem'] < 0 || $dados['ordem'] > 999) {
            $erros['ordem'] = 'A ordem deve ficar entre 0 e 999.';
        }
        if ($dados['limite'] !== '' && (!ctype_digit($dados['limite']) || (int) $dados['limite'] < 1 || (int) $dados['limite'] > 9999)) {
            $erros['limite'] = 'Informe um número de usuários entre 1 e 9999, ou deixe vazio para ilimitado.';
        }

        return $erros;
    }

    /** Cria ou atualiza o plano e substitui a lista de recursos. Retorna o id. */
    public function salvar(?int $id, array $dados): int
    {
        $linha = [
            'nome' => $dados['nome'],
            'descricao' => $dados['descricao'] !== '' ? $dados['descricao'] : null,
            'valor_mensal' => number_format((float) $dados['valor'], 2, '.', ''),
            'ordem' => $dados['ordem'],
            'limite_usuarios' => $dados['limite'] !== '' ? (int) $dados['limite'] : null,
            'destaque' => $dados['destaque'] ? 1 : 0,
            'ativo' => $dados['ativo'] ? 1 : 0,
        ];

        $this->db->beginTransaction();
        try {
            if ($id === null) {
                $this->db->insert('plano', $linha);
                $id = (int) $this->db->lastInsertId();
            } else {
                $this->db->update('plano', $linha, ['id' => $id]);
            }

            $this->db->executeStatement('DELETE FROM plano_recurso WHERE plano_id = ?', [$id]);
            foreach (array_unique($dados['recursos']) as $codigo) {
                if (RecursoPlano::existe($codigo)) {
                    $this->db->insert('plano_recurso', ['plano_id' => $id, 'codigo' => $codigo]);
                }
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }

        return $id;
    }

    public function alternarAtivo(int $id): bool
    {
        $this->db->executeStatement('UPDATE plano SET ativo = 1 - ativo WHERE id = ?', [$id]);

        return (bool) $this->db->fetchOne('SELECT ativo FROM plano WHERE id = ?', [$id]);
    }

    /** @return list<string> */
    private function recursosDe(int $planoId): array
    {
        return array_column($this->db->fetchAllAssociative('SELECT codigo FROM plano_recurso WHERE plano_id = ?', [$planoId]), 'codigo');
    }

    /** @param list<array<string, mixed>> $planos */
    private function anexarRecursos(array $planos): array
    {
        if ($planos === []) {
            return [];
        }
        $ids = array_map(static fn (array $p): int => (int) $p['id'], $planos);
        $marcas = implode(',', array_fill(0, count($ids), '?'));
        $por = [];
        foreach ($this->db->fetchAllAssociative("SELECT plano_id, codigo FROM plano_recurso WHERE plano_id IN ($marcas)", $ids) as $r) {
            $por[(int) $r['plano_id']][] = $r['codigo'];
        }
        foreach ($planos as &$p) {
            $p['recursos'] = $por[(int) $p['id']] ?? [];
        }

        return $planos;
    }
}
