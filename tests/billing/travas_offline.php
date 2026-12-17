<?php
/**
 * Regras puras das travas por plano e da emissão pelo PDV (sem banco).
 * Uso: php tests/billing/travas_offline.php
 */
declare(strict_types=1);

require __DIR__.'/../../src/Module/Fiscal/Nfe/Service/ModeloNotaPdv.php';
require __DIR__.'/../../src/Module/Platform/Billing/RecursoPlano.php';

use App\Module\Fiscal\Nfe\Service\ModeloNotaPdv;
use App\Module\Platform\Billing\RecursoPlano;

$total = 0; $falhas = 0;
$ok = function (string $nome, bool $cond) use (&$total, &$falhas): void {
    $total++;
    echo ($cond ? 'ok    ' : 'FALHA ').$nome."\n";
    if (!$cond) $falhas++;
};

$ok('entrega sempre vira NF-e, mesmo com NFC-e configurada', ModeloNotaPdv::modelo(true, 65) === 55);
$ok('entrega com NF-e configurada continua NF-e', ModeloNotaPdv::modelo(true, 55) === 55);
$ok('balcão segue NFC-e quando configurada', ModeloNotaPdv::modelo(false, 65) === 65);
$ok('balcão segue NF-e quando configurada', ModeloNotaPdv::modelo(false, 55) === 55);
$ok('configuração inválida cai em NFC-e', ModeloNotaPdv::modelo(false, 99) === 65);

$ok('catálogo tem recursos', count(RecursoPlano::codigos()) === 14);
$ok('código existente é reconhecido', RecursoPlano::existe('nfe'));
$ok('código inventado é recusado', !RecursoPlano::existe('recurso_inventado'));
$ok('rótulo de recurso conhecido', RecursoPlano::rotulo('nfce') === 'Emissão de NFC-e');
$ok('rótulo de código desconhecido devolve o próprio código', RecursoPlano::rotulo('xyz') === 'xyz');
$ok('códigos não se repetem', count(RecursoPlano::codigos()) === count(array_unique(RecursoPlano::codigos())));

echo "\n{$total} testes, falhas={$falhas}\n";
exit($falhas === 0 ? 0 : 1);
