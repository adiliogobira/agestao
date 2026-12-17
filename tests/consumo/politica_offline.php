<?php
/** Regras de cobrança do consumo interno (sem banco). Uso: php tests/consumo/politica_offline.php */
declare(strict_types=1);

require __DIR__.'/../../src/Module/ConsumoInterno/Service/PoliticaCobranca.php';
use App\Module\ConsumoInterno\Service\PoliticaCobranca as P;

$total = 0; $falhas = 0;
$ok = function (string $n, bool $c) use (&$total, &$falhas): void { $total++; echo ($c?'ok    ':'FALHA ').$n."\n"; if(!$c) $falhas++; };
$lanca = function (callable $f): bool { try { $f(); return false; } catch (\DomainException) { return true; } };

// Exemplo da especificação: R$ 100,00 com desconto de R$ 20,00 => devido R$ 80,00
$r = P::calcular(P::NORMAL, 10000, 1000, 0, 2000);
$ok('normal com desconto manual R$20: original 100,00', $r['original'] === 10000);
$ok('normal com desconto manual R$20: desconto 20,00', $r['desconto'] === 2000);
$ok('normal com desconto manual R$20: devido 80,00', $r['devido'] === 8000);
$ok('normal com desconto manual: situação PENDENTE', $r['situacao'] === 'PENDENTE');

$r = P::calcular(P::NORMAL, 4550, 2000);
$ok('quantidade 2 x R$45,50 = 91,00', $r['original'] === 9100 && $r['devido'] === 9100);

$r = P::calcular(P::ESPECIAL, 10000, 1000, 1000);   // 10% para colaborador
$ok('preço especial 10% sobre 100,00 = desconto 10,00', $r['desconto'] === 1000 && $r['devido'] === 9000);

$r = P::calcular(P::ESPECIAL, 10000, 1000, 2500, 500); // 25% + R$5 manual
$ok('especial 25% + manual R$5 = devido 70,00', $r['devido'] === 7000 && $r['desconto'] === 3000);

$r = P::calcular(P::SUBSIDIADO, 10000, 1000);
$ok('subsidiado: devido zero, subsídio 100,00', $r['devido'] === 0 && $r['subsidio'] === 10000 && $r['situacao'] === 'SUBSIDIADO');
$ok('subsidiado: desconto manual é recusado', $lanca(fn () => P::calcular(P::SUBSIDIADO, 10000, 1000, 0, 100)));

$r = P::calcular(P::SEM_COBRANCA_POLITICA, 10000, 1000);
$ok('apenas registro: devido zero e sem subsídio', $r['devido'] === 0 && $r['subsidio'] === 0 && $r['situacao'] === 'SEM_COBRANCA');

$ok('desconto maior que o valor é recusado', $lanca(fn () => P::calcular(P::NORMAL, 10000, 1000, 0, 10001)));
$ok('desconto negativo é recusado', $lanca(fn () => P::calcular(P::NORMAL, 10000, 1000, 0, -100)));
$ok('política inexistente é recusada', $lanca(fn () => P::calcular(9, 10000, 1000)));
$ok('quantidade zero é recusada', $lanca(fn () => P::calcular(P::NORMAL, 10000, 0)));

// Pagamentos: situação após cada pagamento
$ok('sem pagamento: PENDENTE', P::situacaoAposPagamento(8000, 0) === 'PENDENTE');
$ok('pagamento parcial: PARCIALMENTE_PAGO', P::situacaoAposPagamento(8000, 3000) === 'PARCIALMENTE_PAGO');
$ok('pagamento total: PAGO', P::situacaoAposPagamento(8000, 8000) === 'PAGO');
$ok('devido zero: SEM_COBRANCA', P::situacaoAposPagamento(0, 0) === 'SEM_COBRANCA');

echo "\n{$total} testes, falhas={$falhas}\n";
exit($falhas === 0 ? 0 : 1);
