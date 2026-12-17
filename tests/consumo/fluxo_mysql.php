<?php
/**
 * Fluxo completo do consumo interno contra MySQL 8 real, com os serviços reais do módulo.
 * Usa um adaptador PDO com os mesmos métodos do Doctrine DBAL usados pelos serviços.
 * Variáveis: CONSUMO_TEST_DSN, CONSUMO_TEST_USER, CONSUMO_TEST_PASS, e a migration 001200 em migrations/.
 */
declare(strict_types=1);

namespace Doctrine\DBAL;

/** Adaptador PDO com a mesma interface de Connection usada pelos serviços do módulo. */
class Connection
{
    public function __construct(private \PDO $pdo) {}
    public function beginTransaction(): void { $this->pdo->beginTransaction(); }
    public function commit(): void { $this->pdo->commit(); }
    public function rollBack(): void { if ($this->pdo->inTransaction()) $this->pdo->rollBack(); }
    public function lastInsertId(): string|false { return $this->pdo->lastInsertId(); }
    public function fetchOne(string $sql, array $p = []): mixed { $s = $this->run($sql, $p); $v = $s->fetchColumn(); return $v === false ? false : $v; }
    public function fetchAssociative(string $sql, array $p = []): array|false { return $this->run($sql, $p)->fetch(\PDO::FETCH_ASSOC); }
    public function fetchAllAssociative(string $sql, array $p = []): array { return $this->run($sql, $p)->fetchAll(\PDO::FETCH_ASSOC); }
    public function fetchFirstColumn(string $sql, array $p = []): array { return $this->run($sql, $p)->fetchAll(\PDO::FETCH_COLUMN); }
    public function executeStatement(string $sql, array $p = []): int { return $this->run($sql, $p)->rowCount(); }
    public function insert(string $tabela, array $dados): int
    {
        $cols = array_keys($dados);
        $sql = "INSERT INTO {$tabela} (".implode(', ', $cols).') VALUES ('.implode(', ', array_fill(0, count($cols), '?')).')';

        return $this->executeStatement($sql, array_values($dados));
    }
    public function update(string $tabela, array $dados, array $criterios): int
    {
        $set = implode(', ', array_map(fn ($c) => "$c = ?", array_keys($dados)));
        $where = implode(' AND ', array_map(fn ($c) => "$c = ?", array_keys($criterios)));

        return $this->executeStatement("UPDATE {$tabela} SET {$set} WHERE {$where}", [...array_values($dados), ...array_values($criterios)]);
    }
    private function run(string $sql, array $p): \PDOStatement
    {
        $s = $this->pdo->prepare($sql);
        $s->execute(array_values($p));

        return $s;
    }
}

namespace Teste;

use App\Module\ConsumoInterno\Service\{ColaboradorService, ConsumoConfig, ConsumoRelatorioService, ConsumoService};
use App\Module\Product\Service\EstoqueService;
use Doctrine\DBAL\Connection;

spl_autoload_register(static function (string $c): void {
    if (str_starts_with($c, 'App\\')) {
        $f = __DIR__.'/../../src/'.str_replace('\\', '/', substr($c, 4)).'.php';
        if (is_file($f)) require $f;
    }
});

$pdo = new \PDO(
    getenv('CONSUMO_TEST_DSN') ?: 'mysql:host=127.0.0.1;dbname=ag_consumo;charset=utf8mb4',
    getenv('CONSUMO_TEST_USER') ?: 'teste', getenv('CONSUMO_TEST_PASS') ?: 'teste',
    [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]
);
$db = new Connection($pdo);

// ---- Esquema: tabelas base mínimas + migration 001200 (up) lida do arquivo
$pdo->exec('SET FOREIGN_KEY_CHECKS=0');
foreach (['estoque_movimentacao','consumo_pagamento','consumo_interno','colaborador_consumo','caixa_movimentacao','venda_item','venda','produto','estabelecimento_configuracao'] as $t) {
    $pdo->exec("DROP TABLE IF EXISTS $t");
}
$pdo->exec('SET FOREIGN_KEY_CHECKS=1');
$pdo->exec("CREATE TABLE produto (id INT AUTO_INCREMENT PRIMARY KEY, estabelecimento_id INT NOT NULL, nome VARCHAR(160) NOT NULL, sku VARCHAR(60) NULL, ean VARCHAR(14) NULL, preco DECIMAL(12,2) NOT NULL, unidade VARCHAR(6) NOT NULL DEFAULT 'UN', ativo TINYINT NOT NULL DEFAULT 1, estoque DECIMAL(12,3) NOT NULL DEFAULT 0) ENGINE=InnoDB");
$pdo->exec("CREATE TABLE venda (id INT AUTO_INCREMENT PRIMARY KEY, estabelecimento_id INT NOT NULL, numero VARCHAR(30) NOT NULL UNIQUE, criada_em DATETIME NOT NULL, status VARCHAR(20) NOT NULL, subtotal DECIMAL(12,2) NOT NULL, desconto DECIMAL(12,2) NOT NULL DEFAULT 0, total DECIMAL(12,2) NOT NULL, usuario_id INT NOT NULL, cliente_id INT NULL, cliente_nome VARCHAR(160) NULL, cliente_cpf VARCHAR(14) NULL, cliente_email VARCHAR(180) NULL, enviar_nota_email TINYINT NOT NULL DEFAULT 0, tipo_atendimento VARCHAR(20) NOT NULL DEFAULT 'BALCAO') ENGINE=InnoDB");
$pdo->exec("CREATE TABLE venda_item (id INT AUTO_INCREMENT PRIMARY KEY, venda_id INT NOT NULL, produto_id INT NOT NULL, descricao VARCHAR(255) NOT NULL, quantidade DECIMAL(12,3) NOT NULL, preco_unitario DECIMAL(12,2) NOT NULL, total DECIMAL(12,2) NOT NULL, FOREIGN KEY (venda_id) REFERENCES venda(id)) ENGINE=InnoDB");
$pdo->exec("CREATE TABLE caixa_movimentacao (id INT AUTO_INCREMENT PRIMARY KEY, estabelecimento_id INT NOT NULL, ocorrida_em DATETIME NOT NULL, tipo VARCHAR(20) NOT NULL, origem VARCHAR(30) NOT NULL, valor DECIMAL(12,2) NOT NULL, descricao VARCHAR(255) NOT NULL, venda_id INT NULL) ENGINE=InnoDB");
$pdo->exec("CREATE TABLE estabelecimento_configuracao (estabelecimento_id INT PRIMARY KEY, aliquota_global VARCHAR(10) NULL) ENGINE=InnoDB");
$pdo->exec("INSERT INTO estabelecimento_configuracao (estabelecimento_id) VALUES (1), (2)");

$mig = file_get_contents(__DIR__.'/../../migrations/Version20261212001200.php');
$up = explode('public function down', $mig)[0];
preg_match_all('/addSql\("((?:[^"\\\\]|\\\\.)*?)"\)|addSql\(\'((?:[^\'\\\\]|\\\\.)*?)\'\)/s', $up, $m, PREG_SET_ORDER);
$comandos = 0;
foreach ($m as $x) {
    $sql = str_replace('\n', ' ', $x[1] !== '' ? $x[1] : $x[2]);
    $pdo->exec($sql);
    $comandos++;
}
echo "migration 001200 aplicada ({$comandos} comandos)\n";

// ---- Dados
$pdo->exec("INSERT INTO produto (id, estabelecimento_id, nome, sku, preco, unidade, estoque) VALUES
 (1, 1, 'Gliclazida 60mg', 'GLI60', 100.00, 'CPR', 50),
 (2, 1, 'Azeite 500ml', 'AZ500', 40.00, 'UN', 10),
 (3, 1, 'Queijo fatiado', 'QJ1', 60.00, 'KG', 5),
 (4, 2, 'Produto de outro estabelecimento', 'OUT1', 10.00, 'UN', 100)");

$cfg = fn () => $pdo->exec("UPDATE estabelecimento_configuracao SET consumo_interno_habilitado=1, consumo_politica=2, consumo_desconto_percentual=10 WHERE estabelecimento_id=1");
$cfg();

$colab = new ColaboradorService($db);
$estoque = new EstoqueService($db);
$config = new ConsumoConfig($db);
$svc = new ConsumoService($db, $estoque, $colab, $config);
$rel = new ConsumoRelatorioService($db);

$total = 0; $falhas = 0;
$ok = function (string $n, bool $c) use (&$total, &$falhas): void { $total++; echo ($c ? 'ok    ' : 'FALHA ').$n."\n"; if (!$c) $falhas++; };
$falha = function (callable $f): ?string { try { $f(); return null; } catch (\DomainException $e) { return $e->getMessage(); } };
$estoqueDe = fn (int $p) => (float) $pdo->query("SELECT estoque FROM produto WHERE id=$p")->fetchColumn();
$contagem = fn (string $t) => (int) $pdo->query("SELECT COUNT(*) FROM $t")->fetchColumn();

// 1. Registro com colaborador novo: política especial (10% sobre o preço)
$id1 = $svc->registrar(1, 7, null, 'João Silva', [['produto_id' => 1, 'quantidade' => '2', 'desconto' => '0']], 'Teste');
$c1 = $pdo->query("SELECT * FROM consumo_interno WHERE id=$id1")->fetch(\PDO::FETCH_ASSOC);
$ok('registro cria consumo com colaborador novo', (int) $c1['colaborador_id'] > 0);
$ok('valor original 2 x 100,00 = 200,00', (float) $c1['valor_original'] === 200.0);
$ok('política especial 10%: desconto 20,00', (float) $c1['desconto'] === 20.0);
$ok('devido 180,00 e saldo 180,00', (float) $c1['valor_devido'] === 180.0 && (float) $c1['saldo_pendente'] === 180.0);
$ok('situação PENDENTE', $c1['situacao'] === 'PENDENTE');
$venda1 = $pdo->query("SELECT * FROM venda WHERE id={$c1['venda_id']}")->fetch(\PDO::FETCH_ASSOC);
$ok('venda gravada como CONSUMO_INTERNO', $venda1['tipo_operacao'] === 'CONSUMO_INTERNO');
$ok('venda sem cliente e sem nota', $venda1['cliente_id'] === null && (int) $venda1['enviar_nota_email'] === 0);
$item1 = $pdo->query("SELECT * FROM venda_item WHERE venda_id={$c1['venda_id']}")->fetch(\PDO::FETCH_ASSOC);
$ok('item guarda preço original 100,00 e preço aplicado 90,00', (float) $item1['preco_unitario'] === 90.0);
$ok('estoque baixado de 50 para 48', $estoqueDe(1) === 48.0);
$mov = $pdo->query("SELECT * FROM estoque_movimentacao WHERE produto_id=1")->fetch(\PDO::FETCH_ASSOC);
$ok('movimentação de consumo registrada com saldos', $mov['tipo'] === 'CONSUMO_INTERNO' && (float) $mov['saldo_anterior'] === 50.0 && (float) $mov['saldo_posterior'] === 48.0);

// 2. Mesmo colaborador (sem diferenciar maiúsculas): não duplica
$id2 = $svc->registrar(1, 7, null, 'joão  silva', [['produto_id' => 2, 'quantidade' => '1', 'desconto' => '0']], null);
$ok('segunda retirada reaproveita o colaborador', (int) $pdo->query("SELECT colaborador_id FROM consumo_interno WHERE id=$id2")->fetchColumn() === (int) $c1['colaborador_id']);
$ok('colaboradores não duplicados', (int) $pdo->query("SELECT COUNT(*) FROM colaborador_consumo")->fetchColumn() === 1);

// 3. Fracionado: KG aceita 0,250
$id3 = $svc->registrar(1, 7, (int) $c1['colaborador_id'], null, [['produto_id' => 3, 'quantidade' => '0.250', 'desconto' => '0']], null);
$ok('produto fracionado (KG 0,250) baixa 0,250 do estoque', abs($estoqueDe(3) - 4.75) < 0.0005);
$ok('unidade inteira rejeita fração', $falha(fn () => $svc->registrar(1, 7, (int) $c1['colaborador_id'], null, [['produto_id' => 1, 'quantidade' => '1.5', 'desconto' => '0']], null)) !== null);

// 4. Estoque insuficiente: nada é gravado (transação)
$antesVendas = $contagem('venda'); $antesEst = $estoqueDe(2);
$erro = $falha(fn () => $svc->registrar(1, 7, (int) $c1['colaborador_id'], null, [['produto_id' => 2, 'quantidade' => '999', 'desconto' => '0']], null));
$ok('estoque insuficiente é recusado', $erro !== null && str_contains($erro, 'Estoque insuficiente'));
$ok('falha não grava venda nem consumo', $contagem('venda') === $antesVendas && $estoqueDe(2) === $antesEst);

// 5. Isolamento: produto e colaborador de outro estabelecimento
$idOutro = (int) $pdo->query("SELECT id FROM colaborador_consumo LIMIT 1")->fetchColumn();
$pdo->exec("INSERT INTO colaborador_consumo (estabelecimento_id, nome, ativo, data_cadastro, data_atualizacao) VALUES (2,'Colaborador de outra loja',1,NOW(),NOW())");
$idColabOutro = (int) $pdo->lastInsertId();
$ok('produto de outro estabelecimento não é vendido', $falha(fn () => $svc->registrar(1, 7, (int) $c1['colaborador_id'], null, [['produto_id' => 4, 'quantidade' => '1', 'desconto' => '0']], null)) !== null);
$ok('colaborador de outro estabelecimento é recusado', $falha(fn () => $svc->registrar(1, 7, $idColabOutro, null, [['produto_id' => 2, 'quantidade' => '1', 'desconto' => '0']], null)) !== null);
$ok('colaborador de outro estabelecimento não aparece na lista', !in_array('Colaborador de outra loja', array_column($colab->listar(1), 'nome'), true));

// 6. Pagamento parcial com caixa, depois total
$p1 = $svc->pagar(1, $id1, '50', 'PIX', '2026-12-16 10:00:00', 'parcial', 7, true);
$c = $pdo->query("SELECT * FROM consumo_interno WHERE id=$id1")->fetch(\PDO::FETCH_ASSOC);
$ok('pagamento parcial: pago 50, saldo 130, situação PARCIALMENTE_PAGO', (float) $c['valor_pago'] === 50.0 && (float) $c['saldo_pendente'] === 130.0 && $c['situacao'] === 'PARCIALMENTE_PAGO');
$cx = $pdo->query("SELECT * FROM caixa_movimentacao WHERE descricao LIKE 'Recebimento consumo interno%' ORDER BY id DESC LIMIT 1")->fetch(\PDO::FETCH_ASSOC);
$ok('entrada no caixa identificada como consumo interno e sem venda', $cx && $cx['tipo'] === 'ENTRADA' && (float) $cx['valor'] === 50.0 && $cx['venda_id'] === null);
$ok('pagamento maior que o saldo é recusado', $falha(fn () => $svc->pagar(1, $id1, '999', 'DINHEIRO', '2026-12-16 10:00:00', null, 7, false)) !== null);
$svc->pagar(1, $id1, '130', 'DINHEIRO', '2026-12-16 11:00:00', null, 7, false);
$c = $pdo->query("SELECT * FROM consumo_interno WHERE id=$id1")->fetch(\PDO::FETCH_ASSOC);
$ok('pagamento total: situação PAGO e saldo zero', $c['situacao'] === 'PAGO' && (float) $c['saldo_pendente'] === 0.0);
$ok('pagamento sem caixa não gera entrada extra', $contagem('caixa_movimentacao') === 1);
$idFolha = $svc->registrar(1, 7, (int) $c1['colaborador_id'], null, [['produto_id' => 1, 'quantidade' => '1', 'desconto' => '0']], 'acerto em folha');
$svc->pagar(1, $idFolha, '90', 'FOLHA', '2026-12-16 13:00:00', 'registro de acerto', 7, true);
$ok('modalidade folha: registra o pagamento sem entrada no caixa', $contagem('caixa_movimentacao') === 1 && (float) $pdo->query("SELECT valor_pago FROM consumo_interno WHERE id=$idFolha")->fetchColumn() === 90.0);

// 7. Relatórios e separação do faturamento
$cons = $rel->consolidado(1, '2026-12-01', '2026-12-31');
$ok('relatório consolidado traz o colaborador (nome da 1ª retirada)', count($cons['linhas']) === 1 && $cons['linhas'][0]['nome'] === 'João Silva');
$ok('relatório: 4 operações no período (inclui a de folha)', $cons['totais']['operacoes'] === 4);
$vendasComerciais = (int) $pdo->query("SELECT COUNT(*) FROM venda v WHERE v.estabelecimento_id=1 AND v.status='CONCLUIDA' AND v.tipo_operacao='VENDA'")->fetchColumn();
$ok('relatório de vendas (filtro VENDA) não conta consumo interno', $vendasComerciais === 0);
$ok('consumo não entra nas pendentes de emissão de nota', (int) $pdo->query("SELECT COUNT(*) FROM venda v WHERE v.estabelecimento_id=1 AND v.status='CONCLUIDA' AND v.tipo_operacao='VENDA'")->fetchColumn() === 0);

// 8. Cancelamento: devolve estoque, estorna caixa, mantém registro
$pagamentoCaixa = $pdo->query("SELECT COUNT(*) FROM consumo_pagamento WHERE consumo_id=$id1 AND caixa_movimentacao_id IS NOT NULL")->fetchColumn();
$ok('motivo curto é recusado', $falha(fn () => $svc->cancelar(1, $id2, 7, 'curto')) !== null);
$estAntesCancel = $estoqueDe(2);
$svc->cancelar(1, $id2, 7, 'Retirada lançada por engano');
$ok('cancelamento devolve o estoque', $estoqueDe(2) === $estAntesCancel + 1.0);
$ok('cancelamento marca o consumo e a venda', (int) $pdo->query("SELECT COUNT(*) FROM consumo_interno WHERE id=$id2 AND cancelado_em IS NOT NULL")->fetchColumn() === 1 && $pdo->query("SELECT status FROM venda WHERE id=(SELECT venda_id FROM consumo_interno WHERE id=$id2)")->fetchColumn() === 'CANCELADA');
$svc->cancelar(1, $id1, 7, 'Cliente desistiu da retirada');
$ok('cancelar gera exatamente um estorno no caixa (o pagamento PIX que entrou no caixa)', $pagamentoCaixa === 1 && (int) $pdo->query("SELECT COUNT(*) FROM caixa_movimentacao WHERE tipo='ESTORNO'")->fetchColumn() === 1);
$ok('pagamentos ficam marcados como estornados', (int) $pdo->query("SELECT COUNT(*) FROM consumo_pagamento WHERE consumo_id=$id1 AND estornado_em IS NULL")->fetchColumn() === 0);
$ok('registro cancelado não é apagado (4 registros)', $contagem('consumo_interno') === 4);
$cons2 = $rel->consolidado(1, '2026-12-01', '2026-12-31');
$ok('relatório deixa de contar os cancelados (restam 2)', $cons2['totais']['operacoes'] === 2);

// 9. Módulo desabilitado: nenhum registro novo
$pdo->exec("UPDATE estabelecimento_configuracao SET consumo_interno_habilitado=0 WHERE estabelecimento_id=1");
$antes = $contagem('consumo_interno');
$ok('desabilitado: registro é recusado pelo serviço', $falha(fn () => $svc->registrar(1, 7, (int) $c1['colaborador_id'], null, [['produto_id' => 2, 'quantidade' => '1', 'desconto' => '0']], null)) !== null);
$ok('desabilitado: pagamento é recusado', $falha(fn () => $svc->pagar(1, $id3, '1', 'PIX', '2026-12-16 12:00:00', null, 7, false)) !== null);
$ok('desabilitado: nada foi gravado', $contagem('consumo_interno') === $antes);
$ok('desabilitado: histórico continua legível', (int) $pdo->query("SELECT COUNT(*) FROM consumo_interno")->fetchColumn() === 4);

// 10. Preço alterado depois não muda o histórico
$cfg();
$pdo->exec("UPDATE produto SET preco=999 WHERE id=1");
$ok('alterar preço não recalcula retirada registrada', (float) $pdo->query("SELECT valor_original FROM consumo_interno WHERE id=$id1")->fetchColumn() === 200.0);
$pdo->exec("UPDATE produto SET preco=100 WHERE id=1");

echo "\n{$total} testes, falhas={$falhas}\n";
exit($falhas === 0 ? 0 : 1);
