<?php
/**
 * Testes das partes puras da abstração fiscal (sem banco nem Symfony).
 * Uso: php tests/fiscal/run.php
 */
declare(strict_types=1);

require_once __DIR__.'/../../src/Module/Fiscal/Nfe/Dto/NfeStatus.php';
require_once __DIR__.'/../../src/Module/Fiscal/Nfe/Service/NfeCalculator.php';
require_once __DIR__.'/../../src/Module/Fiscal/Service/DocumentoRules.php';
require_once __DIR__.'/../../src/Module/Fiscal/Service/TributacaoRules.php';

use App\Module\Fiscal\Nfe\Dto\NfeStatus;
use App\Module\Fiscal\Nfe\Service\NfeCalculator;
use App\Module\Fiscal\Service\DocumentoRules;
use App\Module\Fiscal\Service\TributacaoRules;

$falhas = 0;
$total = 0;
$check = function (string $nome, bool $ok) use (&$falhas, &$total): void {
    $total++;
    if (!$ok) {
        $falhas++;
        echo "FALHOU: {$nome}\n";
    }
};

// Rateio do desconto: a soma tem que bater exatamente.
$partes = NfeCalculator::ratearDesconto([1000, 2000, 3000], 100);
$check('rateio soma exata', array_sum($partes) === 100);
$check('rateio proporcional', $partes[0] === 16 && $partes[1] === 33 && $partes[2] === 51);
$check('rateio sem desconto', NfeCalculator::ratearDesconto([500, 500], 0) === [0, 0]);
$check('rateio um item', NfeCalculator::ratearDesconto([12345], 345) === [345]);
$check('rateio com centavos ímpares', array_sum(NfeCalculator::ratearDesconto([333, 333, 334], 7)) === 7);

// Imposto: base × alíquota, arredondado ao centavo.
$check('ICMS 12% de R$ 3.589,92', NfeCalculator::imposto(358992, '12.0000') === 43079);
$check('alíquota zero', NfeCalculator::imposto(358992, '0.0000') === 0);
$check('base zero', NfeCalculator::imposto(0, '18.0000') === 0);
$check('conversão de reais', NfeCalculator::reais(358992) === '3589.92');
$check('conversão para centavos', NfeCalculator::centavos('0.2216') === 22);

// Documento: CNPJ com dígitos verificadores.
$check('CNPJ válido', DocumentoRules::cnpjValido('11222333000181'));
$check('CNPJ com DV errado', !DocumentoRules::cnpjValido('11222333000182'));
$check('CNPJ repetido', !DocumentoRules::cnpjValido('11111111111111'));
$check('CNPJ tamanho', !DocumentoRules::cnpjValido('1122233300018'));

// Status do provedor: desconhecido nunca vira autorizado.
$check('autorizado', NfeStatus::doProvedor('autorizado') === NfeStatus::AUTORIZADA);
$check('rejeitada', NfeStatus::doProvedor('Rejeitada') === NfeStatus::REJEITADA);
$check('processando', NfeStatus::doProvedor('processando') === NfeStatus::EM_PROCESSAMENTO);
$check('desconhecido vira erro', NfeStatus::doProvedor('qualquer-coisa') === NfeStatus::ERRO);
$check('vazio vira erro', NfeStatus::doProvedor('') === NfeStatus::ERRO);

// Regras de situação tributária e formatos.
$check('CST é tributável com alíquota', TributacaoRules::situacaoValida('00'));
$check('CSOSN 101 válido', TributacaoRules::situacaoValida('101'));
$check('situação inventada inválida', !TributacaoRules::situacaoValida('77'));
$check('isenta não admite ICMS', TributacaoRules::semIcms('40'));
$check('tributada admite ICMS', !TributacaoRules::semIcms('00'));
$check('NCM do exemplo (30049079)', TributacaoRules::ncmValido('30049079'));
$check('CFOP do exemplo (5102)', TributacaoRules::cfopValido('5102'));
$check('origem 0 válida', TributacaoRules::origemValida('0'));
$check('origem vazia inválida', !TributacaoRules::origemValida(''));
$check('origem 9 inválida', !TributacaoRules::origemValida('9'));
$check('EAN válido', TributacaoRules::gtinValido('4006381333931'));
$check('EAN com DV errado', !TributacaoRules::gtinValido('4006381333932'));
$check('ANVISA 13 dígitos', TributacaoRules::anvisaValido('1023512600079'));
$check('alíquota acima de 100 inválida', !TributacaoRules::aliquotaValida('101'));

echo sprintf("%d de %d testes passaram.\n", $total - $falhas, $total);
exit($falhas === 0 ? 0 : 1);
