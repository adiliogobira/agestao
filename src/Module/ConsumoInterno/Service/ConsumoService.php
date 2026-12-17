<?php
declare(strict_types=1);

namespace App\Module\ConsumoInterno\Service;

use App\Module\Product\Service\EstoqueService;
use Doctrine\DBAL\Connection;

/**
 * Registro, pagamento e cancelamento do consumo interno.
 *
 * Cada retirada vira uma linha em `venda` com tipo_operacao = CONSUMO_INTERNO (sem cliente, sem NF-e,
 * sem comissão). Itens reaproveitam `venda_item`, com o preço original preservado. Tudo roda numa
 * transação: estoque, movimentação, cabeçalho do consumo e itens são gravados juntos ou não são.
 */
final class ConsumoService
{
    public const TIPO_OPERACAO = 'CONSUMO_INTERNO';
    /** Unidades que só aceitam quantidade inteira. As demais (KG, L, M...) aceitam fração. */
    private const UNIDADES_INTEIRAS = ['UN', 'CX', 'PC', 'PCT', 'FR', 'CPR', 'AMP', 'CART', 'DZ', 'PAR', 'ROLO', 'SC', 'CJ', 'GL'];
    /** FOLHA é apenas registro da modalidade de acerto: não gera ação automática nem entrada no caixa. */
    private const FORMAS = ['DINHEIRO', 'PIX', 'CREDITO', 'DEBITO', 'FOLHA'];

    public function __construct(
        private readonly Connection $db,
        private readonly EstoqueService $estoque,
        private readonly ColaboradorService $colaboradores,
        private readonly ConsumoConfig $config,
    ) {}

    /**
     * @param list<array{produto_id: int, quantidade: string, desconto: string}> $itens
     * @return int id do consumo registrado
     */
    public function registrar(int $tenant, int $usuario, ?int $colaboradorId, ?string $colaboradorNome, array $itens, ?string $observacao): int
    {
        $cfg = $this->config->obter($tenant);
        if (!$cfg['habilitado']) {
            throw new \DomainException('O registro de consumo interno está desabilitado para este estabelecimento.');
        }
        if ($itens === []) {
            throw new \DomainException('Adicione pelo menos um produto à retirada.');
        }

        $this->db->beginTransaction();
        try {
            $colaboradorId = $colaboradorId !== null
                ? $this->validarColaborador($tenant, $colaboradorId)
                : $this->colaboradores->obterOuCriar($tenant, (string) $colaboradorNome);

            $linhas = [];
            foreach ($itens as $item) {
                $produto = $this->db->fetchAssociative(
                    'SELECT id, nome, preco, unidade, ativo FROM produto WHERE id = ? AND estabelecimento_id = ?',
                    [$item['produto_id'], $tenant]
                );
                if ($produto === false || (int) $produto['ativo'] !== 1) {
                    throw new \DomainException('Produto inexistente ou inativo na retirada.');
                }
                $qtdMil = $this->quantidadeMilesimos((string) $item['quantidade'], (string) $produto['unidade']);
                $calc = PoliticaCobranca::calcular(
                    $cfg['politica'],
                    NumeroMonetario::centavos((string) $produto['preco']),
                    $qtdMil,
                    $cfg['desconto_bp'],
                    NumeroMonetario::centavos((string) $item['desconto'])
                );
                $linhas[] = ['produto' => $produto, 'qtd_mil' => $qtdMil, 'calc' => $calc];
            }

            $original = array_sum(array_column(array_column($linhas, 'calc'), 'original'));
            $desconto = array_sum(array_column(array_column($linhas, 'calc'), 'desconto'));
            $subsidio = array_sum(array_column(array_column($linhas, 'calc'), 'subsidio'));
            $devido = array_sum(array_column(array_column($linhas, 'calc'), 'devido'));
            $agora = date('Y-m-d H:i:s');
            $numero = 'CI'.date('ymdHis').bin2hex(random_bytes(2));

            $this->db->insert('venda', [
                'estabelecimento_id' => $tenant,
                'numero' => $numero,
                'criada_em' => $agora,
                'status' => 'CONCLUIDA',
                'subtotal' => NumeroMonetario::reais($original),
                'desconto' => NumeroMonetario::reais($desconto + $subsidio),
                'total' => NumeroMonetario::reais($devido),
                'usuario_id' => $usuario,
                'tipo_operacao' => self::TIPO_OPERACAO,
            ]);
            $vendaId = (int) $this->db->lastInsertId();

            foreach ($linhas as $l) {
                $this->db->insert('venda_item', [
                    'venda_id' => $vendaId,
                    'produto_id' => $l['produto']['id'],
                    'descricao' => mb_substr((string) $l['produto']['nome'], 0, 255),
                    'quantidade' => number_format($l['qtd_mil'] / 1000, 3, '.', ''),
                    'preco_unitario' => NumeroMonetario::reais($l['calc']['unitario']),
                    'preco_original' => NumeroMonetario::reais(NumeroMonetario::centavos((string) $l['produto']['preco'])),
                    'total' => NumeroMonetario::reais($l['calc']['devido']),
                ]);
                // Baixa de estoque e movimentação na mesma transação.
                $this->estoque->baixar($tenant, (int) $l['produto']['id'], number_format($l['qtd_mil'] / 1000, 3, '.', ''), 'CONSUMO_INTERNO', 'venda', $vendaId, $usuario);
            }

            $situacao = $devido > 0 ? 'PENDENTE' : ($subsidio > 0 ? 'SUBSIDIADO' : 'SEM_COBRANCA');
            $this->db->insert('consumo_interno', [
                'estabelecimento_id' => $tenant,
                'venda_id' => $vendaId,
                'colaborador_id' => $colaboradorId,
                'politica' => $cfg['politica'],
                'valor_original' => NumeroMonetario::reais($original),
                'desconto' => NumeroMonetario::reais($desconto),
                'subsidio' => NumeroMonetario::reais($subsidio),
                'valor_devido' => NumeroMonetario::reais($devido),
                'valor_pago' => '0.00',
                'saldo_pendente' => NumeroMonetario::reais($devido),
                'situacao' => $situacao,
                'observacao' => $observacao !== null && $observacao !== '' ? mb_substr($observacao, 0, 500) : null,
                'criado_por' => $usuario,
                'criado_em' => $agora,
                'atualizado_em' => $agora,
            ]);
            $consumoId = (int) $this->db->lastInsertId();

            $this->db->commit();

            return $consumoId;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Registra um pagamento (parcial ou total). Com $receberNoCaixa, gera a entrada no caixa
     * identificada como consumo interno. Sem a opção, apenas registra o recebimento.
     */
    public function pagar(int $tenant, int $consumoId, string $valor, string $forma, string $dataPagamento, ?string $observacao, int $usuario, bool $receberNoCaixa): void
    {
        if (!$this->config->habilitado($tenant)) {
            throw new \DomainException('O consumo interno está desabilitado: não é possível registrar pagamentos.');
        }
        if (!in_array($forma, self::FORMAS, true)) {
            throw new \DomainException('Forma de pagamento inválida.');
        }
        if ($forma === 'FOLHA') {
            $receberNoCaixa = false;
        }
        $valorC = NumeroMonetario::centavos($valor);
        if ($valorC <= 0) {
            throw new \DomainException('O valor pago deve ser maior que zero.');
        }

        $this->db->beginTransaction();
        try {
            $c = $this->db->fetchAssociative(
                'SELECT c.*, v.numero FROM consumo_interno c JOIN venda v ON v.id = c.venda_id
                 WHERE c.id = ? AND c.estabelecimento_id = ? FOR UPDATE',
                [$consumoId, $tenant]
            );
            if ($c === false) {
                throw new \DomainException('Consumo não encontrado neste estabelecimento.');
            }
            if ($c['cancelado_em'] !== null) {
                throw new \DomainException('Não é possível pagar um consumo cancelado.');
            }
            $saldo = NumeroMonetario::centavos((string) $c['saldo_pendente']);
            if ($valorC > $saldo) {
                throw new \DomainException('O valor informado é maior que o saldo pendente de '.NumeroMonetario::formatar($saldo).'.');
            }

            $caixaId = null;
            if ($receberNoCaixa) {
                $this->db->insert('caixa_movimentacao', [
                    'estabelecimento_id' => $tenant,
                    'ocorrida_em' => $dataPagamento,
                    'tipo' => 'ENTRADA',
                    'origem' => $forma,
                    'valor' => NumeroMonetario::reais($valorC),
                    'descricao' => 'Recebimento consumo interno '.$c['numero'],
                    'venda_id' => null,
                ]);
                $caixaId = (int) $this->db->lastInsertId();
            }

            $this->db->insert('consumo_pagamento', [
                'estabelecimento_id' => $tenant,
                'consumo_id' => $consumoId,
                'valor' => NumeroMonetario::reais($valorC),
                'forma' => $forma,
                'data_pagamento' => $dataPagamento,
                'observacao' => $observacao !== null && $observacao !== '' ? mb_substr($observacao, 0, 500) : null,
                'registrado_por' => $usuario,
                'caixa_movimentacao_id' => $caixaId,
                'criado_em' => date('Y-m-d H:i:s'),
            ]);

            $devido = NumeroMonetario::centavos((string) $c['valor_devido']);
            $pagoTotal = NumeroMonetario::centavos((string) $c['valor_pago']) + $valorC;
            $this->db->update('consumo_interno', [
                'valor_pago' => NumeroMonetario::reais($pagoTotal),
                'saldo_pendente' => NumeroMonetario::reais($devido - $pagoTotal),
                'situacao' => PoliticaCobranca::situacaoAposPagamento($devido, $pagoTotal),
                'atualizado_em' => date('Y-m-d H:i:s'),
            ], ['id' => $consumoId]);

            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Cancela o consumo: devolve o estoque, estorna os pagamentos que entraram no caixa e marca a operação.
     * O registro não é apagado; fica como cancelado e auditado.
     */
    public function cancelar(int $tenant, int $consumoId, int $usuario, string $motivo): void
    {
        $motivo = trim($motivo);
        if (mb_strlen($motivo) < 10) {
            throw new \DomainException('Informe o motivo do cancelamento (mínimo de 10 caracteres).');
        }

        $this->db->beginTransaction();
        try {
            $c = $this->db->fetchAssociative(
                'SELECT c.*, v.numero, c.venda_id FROM consumo_interno c JOIN venda v ON v.id = c.venda_id
                 WHERE c.id = ? AND c.estabelecimento_id = ? FOR UPDATE',
                [$consumoId, $tenant]
            );
            if ($c === false) {
                throw new \DomainException('Consumo não encontrado neste estabelecimento.');
            }
            if ($c['cancelado_em'] !== null) {
                throw new \DomainException('Este consumo já está cancelado.');
            }

            $agora = date('Y-m-d H:i:s');
            $pagamentos = $this->db->fetchAllAssociative(
                'SELECT * FROM consumo_pagamento WHERE consumo_id = ? AND estornado_em IS NULL',
                [$consumoId]
            );
            foreach ($pagamentos as $p) {
                if ($p['caixa_movimentacao_id'] !== null) {
                    $this->db->insert('caixa_movimentacao', [
                        'estabelecimento_id' => $tenant,
                        'ocorrida_em' => $agora,
                        'tipo' => 'ESTORNO',
                        'origem' => $p['forma'],
                        'valor' => $p['valor'],
                        'descricao' => 'Estorno consumo interno '.$c['numero'],
                        'venda_id' => null,
                    ]);
                }
                $this->db->update('consumo_pagamento', ['estornado_em' => $agora, 'estornado_por' => $usuario], ['id' => $p['id']]);
            }

            $itens = $this->db->fetchAllAssociative('SELECT produto_id, quantidade FROM venda_item WHERE venda_id = ?', [$c['venda_id']]);
            foreach ($itens as $i) {
                $this->estoque->estornar($tenant, (int) $i['produto_id'], (string) $i['quantidade'], 'ESTORNO_CONSUMO_INTERNO', 'venda', (int) $c['venda_id'], $usuario);
            }

            $this->db->update('venda', ['status' => 'CANCELADA'], ['id' => $c['venda_id'], 'estabelecimento_id' => $tenant]);
            $this->db->update('consumo_interno', [
                'cancelado_em' => $agora,
                'cancelado_por' => $usuario,
                'observacao' => mb_substr(trim(($c['observacao'] ? $c['observacao'].' | ' : '').'Cancelado: '.$motivo), 0, 500),
                'valor_pago' => '0.00',
                'saldo_pendente' => '0.00',
                'atualizado_em' => $agora,
            ], ['id' => $consumoId]);

            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    private function validarColaborador(int $tenant, int $colaboradorId): int
    {
        if ($this->colaboradores->ativo($tenant, $colaboradorId) === null) {
            throw new \DomainException('Colaborador inexistente ou desativado.');
        }

        return $colaboradorId;
    }

    /** Quantidade em milésimos, validando frações conforme a unidade do produto. */
    private function quantidadeMilesimos(string $quantidade, string $unidade): int
    {
        if (!preg_match('/^\d{1,6}(\.\d{1,3})?$/', $quantidade) || (float) $quantidade <= 0) {
            throw new \DomainException('Quantidade inválida: use número positivo com até 3 casas decimais.');
        }
        $milesimos = (int) round((float) $quantidade * 1000);
        if (in_array(strtoupper($unidade), self::UNIDADES_INTEIRAS, true) && $milesimos % 1000 !== 0) {
            throw new \DomainException("A unidade {$unidade} aceita apenas quantidades inteiras.");
        }

        return $milesimos;
    }
}
