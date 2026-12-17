<?php
declare(strict_types=1);

namespace App\Module\Lgpd\Service;

use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Direitos do titular e registros de LGPD.
 *
 * Eliminação: remove dados pessoais do cadastro e das cópias nas vendas. Documentos fiscais já
 * autorizados (XML) e a escrituração de vendas são mantidos pelo prazo legal de guarda; a
 * anonimização vale para o restante.
 */
final class LgpdService
{
    public function __construct(
        private readonly Connection $db,
        #[Autowire('%lgpd_versao%')] private readonly string $versao,
    ) {}

    public function versao(): string
    {
        return $this->versao;
    }

    public function consentimentoRegistrado(int $usuarioId): bool
    {
        return (bool) $this->db->fetchOne('SELECT 1 FROM lgpd_consentimento WHERE usuario_id = ? AND versao = ?', [$usuarioId, $this->versao]);
    }

    public function registrarConsentimento(int $usuarioId, int $estabelecimentoId): void
    {
        $this->db->executeStatement(
            'INSERT IGNORE INTO lgpd_consentimento (usuario_id, versao, aceito_em) VALUES (?, ?, NOW())',
            [$usuarioId, $this->versao]
        );
        $this->registrar($estabelecimentoId, $usuarioId, 'CONSENTIMENTO', 'usuario', $usuarioId);
    }

    public function registrar(int $estabelecimentoId, ?int $usuarioId, string $acao, ?string $alvoTipo = null, ?int $alvoId = null): void
    {
        $this->db->insert('lgpd_registro', [
            'estabelecimento_id' => $estabelecimentoId,
            'usuario_id' => $usuarioId,
            'acao' => $acao,
            'alvo_tipo' => $alvoTipo,
            'alvo_id' => $alvoId,
            'criado_em' => date('Y-m-d H:i:s'),
        ]);
    }

    public function registrosRecentes(int $estabelecimentoId, int $limite = 20): array
    {
        return $this->db->fetchAllAssociative(
            'SELECT * FROM lgpd_registro WHERE estabelecimento_id = ? ORDER BY id DESC LIMIT '.(int) $limite,
            [$estabelecimentoId]
        );
    }

    /** Dados que o estabelecimento tem sobre o cliente, para entregar ao titular. */
    public function exportarTitular(int $estabelecimentoId, int $clienteId): ?array
    {
        $cliente = $this->db->fetchAssociative('SELECT * FROM cliente WHERE id = ? AND estabelecimento_id = ?', [$clienteId, $estabelecimentoId]);
        if (!$cliente) {
            return null;
        }
        unset($cliente['password_hash']);

        return [
            'gerado_em' => date('c'),
            'cliente' => $cliente,
            'enderecos' => $this->db->fetchAllAssociative('SELECT * FROM cliente_endereco WHERE cliente_id = ?', [$clienteId]),
            'vendas' => $this->db->fetchAllAssociative(
                'SELECT numero, criada_em, total, tipo_atendimento FROM venda WHERE cliente_id = ? AND estabelecimento_id = ? ORDER BY criada_em',
                [$clienteId, $estabelecimentoId]
            ),
        ];
    }

    /** @return bool false quando o cliente não existe neste estabelecimento */
    public function anonimizarTitular(int $estabelecimentoId, int $clienteId, int $usuarioId): bool
    {
        $existe = $this->db->fetchOne('SELECT 1 FROM cliente WHERE id = ? AND estabelecimento_id = ?', [$clienteId, $estabelecimentoId]);
        if (!$existe) {
            return false;
        }

        $this->db->beginTransaction();
        try {
            // CPF é único por estabelecimento e obrigatório: recebe um marcador único, sem relação com o titular.
            $this->db->executeStatement(
                "UPDATE cliente SET nome = 'CLIENTE ANONIMIZADO', cpf = ?, rg = NULL, data_nascimento = NULL,
                    telefone = NULL, email = NULL, password_hash = NULL, receber_email = 0, ativo = 0
                 WHERE id = ?",
                ['ANON'.str_pad((string) $clienteId, 10, '0', STR_PAD_LEFT), $clienteId]
            );
            $this->db->executeStatement('DELETE FROM cliente_endereco WHERE cliente_id = ?', [$clienteId]);
            $this->db->executeStatement(
                "DELETE vt FROM venda_entrega vt INNER JOIN venda v ON v.id = vt.venda_id WHERE v.cliente_id = ?",
                [$clienteId]
            );
            $this->db->executeStatement(
                "UPDATE venda SET cliente_nome = 'Cliente anonimizado', cliente_cpf = NULL, cliente_email = NULL, enviar_nota_email = 0
                 WHERE cliente_id = ?",
                [$clienteId]
            );
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }

        $this->registrar($estabelecimentoId, $usuarioId, 'ANONIMIZACAO', 'cliente', $clienteId);

        return true;
    }
}
