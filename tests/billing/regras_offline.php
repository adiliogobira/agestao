<?php
/**
 * Regras de cobrança e validação de webhook, sem banco nem rede.
 * Uso: php tests/billing/regras_offline.php
 */
declare(strict_types=1);

require __DIR__.'/../../src/Module/Platform/Billing/PeriodoAssinatura.php';
require __DIR__.'/../../src/Module/Platform/Billing/MercadoPagoAssinatura.php';

use App\Module\Platform\Billing\MercadoPagoAssinatura;
use App\Module\Platform\Billing\PeriodoAssinatura;

$total = 0; $falhas = 0;
$ok = function (string $nome, bool $cond) use (&$total, &$falhas): void {
    $total++;
    echo ($cond ? 'ok    ' : 'FALHA ').$nome."\n";
    if (!$cond) $falhas++;
};

$hoje = new DateTimeImmutable('2026-12-15');
$ok('primeiro pagamento: um mês a partir do pagamento', PeriodoAssinatura::apos(null, $hoje) === '2027-01-15');
$ok('pagamento antecipado soma ao período vigente', PeriodoAssinatura::apos('2027-01-10', $hoje) === '2027-02-10');
$ok('período vencido recomeça do pagamento', PeriodoAssinatura::apos('2026-11-01', $hoje) === '2027-01-15');
$ok('dias restantes positivos', PeriodoAssinatura::diasRestantes('2026-12-20', $hoje) === 5);
$ok('dias vencidos negativos', PeriodoAssinatura::diasRestantes('2026-12-10', $hoje) === -5);
$ok('sem data não calcula', PeriodoAssinatura::diasRestantes(null, $hoje) === null);

$segredo = 'segredo-de-teste';
$ts = '1700000000';
$assinatura = hash_hmac('sha256', "id:123;request-id:req-1;ts:{$ts};", $segredo);
$cab = "ts={$ts},v1={$assinatura}";
$ok('assinatura válida é aceita', MercadoPagoAssinatura::validar($cab, 'req-1', '123', $segredo));
$ok('id trocado é recusado', !MercadoPagoAssinatura::validar($cab, 'req-1', '124', $segredo));
$ok('request-id trocado é recusado', !MercadoPagoAssinatura::validar($cab, 'req-2', '123', $segredo));
$ok('segredo errado é recusado', !MercadoPagoAssinatura::validar($cab, 'req-1', '123', 'outro'));
$ok('sem segredo configurado nada passa', !MercadoPagoAssinatura::validar($cab, 'req-1', '123', ''));
$ok('cabeçalho ausente é recusado', !MercadoPagoAssinatura::validar('', 'req-1', '123', $segredo));

echo "\n{$total} testes, falhas={$falhas}\n";
exit($falhas === 0 ? 0 : 1);
