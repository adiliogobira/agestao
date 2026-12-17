<?php
/**
 * Testes offline do emissor sped-nfe: monta o XML de NF-e (55) e NFC-e (65), assina com um
 * certificado de teste e valida contra o XSD do próprio sped-nfe. Não acessa a SEFAZ.
 *
 * Uso: php tests/fiscal/sped_offline.php
 * Requer: composer install (vendor/autoload.php) ou NFE_TEST_AUTOLOAD=/caminho/autoload.php
 */
declare(strict_types=1);

$autoload = is_file(__DIR__.'/../../vendor/autoload.php')
    ? __DIR__.'/../../vendor/autoload.php'
    : getenv('NFE_TEST_AUTOLOAD');
if (!$autoload || !is_file($autoload)) {
    fwrite(STDERR, "Instale as dependências (composer install) ou defina NFE_TEST_AUTOLOAD.\n");
    exit(2);
}
require $autoload;
spl_autoload_register(static function (string $classe): void {
    if (strncmp($classe, 'App\\', 4) === 0) {
        $arquivo = __DIR__.'/../../src/'.str_replace('\\', '/', substr($classe, 4)).'.php';
        if (is_file($arquivo)) {
            require $arquivo;
        }
    }
});

use App\Module\Fiscal\Nfe\Dto\NfeRequest;
use App\Module\Fiscal\Nfe\Gateway\SpedXmlMapper;
use NFePHP\Common\Certificate;
use NFePHP\NFe\Tools;

// ---- Certificado de teste (CNPJ no padrão ICP-Brasil) -------------------------------------------
$dir = sys_get_temp_dir().'/nfe-teste-'.getmypid();
@mkdir($dir, 0700, true);
file_put_contents($dir.'/ca.cnf', "[req]\ndistinguished_name = dn\nx509_extensions = v3\nprompt = no\n[dn]\nC = BR\nO = Teste\nCN = EMPRESA TESTE:11222333000181\n[v3]\nsubjectAltName = otherName:2.16.76.1.3.3;UTF8:11222333000181\n");
shell_exec("cd {$dir} && openssl req -x509 -newkey rsa:2048 -nodes -keyout key.pem -out cert.pem -days 30 -config ca.cnf -sha256 2>/dev/null && openssl pkcs12 -export -out teste.pfx -inkey key.pem -in cert.pem -passout pass:teste123 2>/dev/null");
$certificado = Certificate::readPfx((string) file_get_contents($dir.'/teste.pfx'), 'teste123');

// ---- Dados de exemplo -----------------------------------------------------------------------------
$endereco = ['logradouro' => 'RUA TESTE', 'numero' => '100', 'complemento' => null, 'bairro' => 'CENTRO',
    'cidade' => 'BELO HORIZONTE', 'uf' => 'MG', 'cep' => '30100000', 'codigo_municipio' => '3106200'];

$emitente = ['cnpj' => '11222333000181', 'razao_social' => 'EMPRESA TESTE LTDA', 'inscricao_estadual' => '0123456789',
    'regime_tributario' => 3, 'endereco' => $endereco];

$imposto = fn (string $cst, string $aliq = '0.0000', string $base = '0.00', string $valor = '0.00') =>
    ['cst' => $cst, 'aliquota' => $aliq, 'base' => $base, 'valor' => $valor];

function item(int $n, array $icms, array $pis, array $cofins, array $ipi = ['cst' => null, 'aliquota' => '0.0000', 'base' => '0.00', 'valor' => '0.00']): array
{
    return ['numero' => $n, 'codigo' => 'P'.$n, 'descricao' => 'GLICLAZIDA 60MG CPR', 'ean' => 'SEM GTIN',
        'ncm' => '30049079', 'cest' => null, 'cfop' => '5102', 'unidade' => 'CPR', 'origem' => 0,
        'quantidade' => '16.200', 'valor_unitario' => '0.22', 'valor_bruto' => '3.56', 'desconto' => '0.00',
        'valor_liquido' => '3.56', 'icms' => $icms, 'ipi' => $ipi, 'pis' => $pis, 'cofins' => $cofins];
}

$icmsCst00 = ['tipo' => 'CST', 'situacao' => '00', 'aliquota' => '12.0000', 'base' => '3.56', 'valor' => '0.43'];
$icmsCsosn102 = ['tipo' => 'CSOSN', 'situacao' => '102', 'aliquota' => '0.0000', 'base' => '0.00', 'valor' => '0.00'];
$pisNt = $imposto('07'); $cofinsNt = $imposto('07');

$identificacao = fn (int $modelo) => ['ambiente' => 2, 'serie' => 1, 'numero' => 15, 'modelo' => $modelo,
    'natureza' => 'Venda de mercadoria', 'data_emissao' => date(DATE_ATOM), 'identificador_local' => 'T1'];

$pagamentos = [['tipo' => '01', 'valor' => '3.56']];
$totais = ['produtos' => '3.56', 'desconto' => '0.00', 'icms_base' => '3.56', 'icms' => '0.43', 'ipi' => '0.00',
    'pis' => '0.00', 'cofins' => '0.00', 'total' => '3.56'];

$destinatarioCpf = ['nome' => 'MARIA SILVA', 'tipo_documento' => 'CPF', 'documento' => '12345678909',
    'email' => 'maria@example.com', 'endereco' => null];

// ---- Execução -------------------------------------------------------------------------------------
$mapper = new SpedXmlMapper();
$total = 0; $falhas = 0;
$verifica = function (string $nome, callable $teste) use (&$total, &$falhas): void {
    $total++;
    try {
        $teste();
        echo "ok    {$nome}\n";
    } catch (\Throwable $e) {
        $falhas++;
        echo "FALHA {$nome}: ".$e->getMessage()."\n";
    }
};
$assinar = function (NfeRequest $r, ?array $csc = null) use ($mapper, $certificado): string {
    $config = ['atualizacao' => date('Y-m-d H:i:s'), 'tpAmb' => 2, 'razaosocial' => 'EMPRESA TESTE LTDA',
        'cnpj' => '11222333000181', 'siglaUF' => 'MG', 'schemes' => 'PL_009_V4', 'versao' => '4.00'];
    if ($csc) { $config['CSC'] = $csc['token']; $config['CSCid'] = $csc['id']; }
    $tools = new Tools(json_encode($config), $certificado);

    return $tools->signNFe($mapper->montar($r)->montaNFe());
};

$verifica('NF-e 55 com CST 00 e CPF do destinatário: monta, assina e valida XSD', function () use ($assinar, $emitente, $identificacao, $pagamentos, $totais, $destinatarioCpf, $icmsCst00, $pisNt, $cofinsNt, $imposto) {
    $r = new NfeRequest($identificacao(55), $emitente, $destinatarioCpf, [item(1, $icmsCst00, $pisNt, $cofinsNt)], $pagamentos, $totais);
    $xml = $assinar($r);
    if (!str_contains($xml, '<mod>55</mod>')) throw new \RuntimeException('modelo 55 ausente no XML');
    if (!str_contains($xml, '<Signature')) throw new \RuntimeException('XML não assinado');
});

$verifica('NF-e 55 com CSOSN 102 e sem destinatário identificado', function () use ($assinar, $emitente, $identificacao, $pagamentos, $totais, $icmsCsosn102, $pisNt, $cofinsNt) {
    $emitenteSimples = $emitente;
    $emitenteSimples['regime_tributario'] = 1;
    $r = new NfeRequest($identificacao(55), $emitenteSimples, null, [item(1, $icmsCsosn102, $pisNt, $cofinsNt)], $pagamentos, $totais);
    $xml = $assinar($r);
    if (!str_contains($xml, '<CSOSN>102</CSOSN>')) throw new \RuntimeException('CSOSN 102 ausente');
});

$verifica('NFC-e 65 com CSC: monta, assina, valida XSD e inclui QR Code', function () use ($assinar, $emitente, $identificacao, $pagamentos, $totais, $icmsCst00, $pisNt, $cofinsNt) {
    $r = new NfeRequest($identificacao(65), $emitente, null, [item(1, $icmsCst00, $pisNt, $cofinsNt)], $pagamentos, $totais);
    $xml = $assinar($r, ['id' => '000001', 'token' => 'CSC-TESTE-0123456789']);
    if (!str_contains($xml, '<mod>65</mod>')) throw new \RuntimeException('modelo 65 ausente');
    if (!str_contains($xml, '<qrCode>')) throw new \RuntimeException('QR Code ausente no NFC-e');
});

$verifica('NFC-e 65 com entrega é recusada antes de montar', function () use ($mapper, $emitente, $identificacao, $pagamentos, $totais, $icmsCst00, $pisNt, $cofinsNt, $destinatarioCpf) {
    $entrega = ['logradouro' => 'RUA B', 'numero' => '1', 'complemento' => null, 'bairro' => 'X', 'cidade' => 'Y', 'uf' => 'MG', 'cep' => '30100000', 'codigo_municipio' => '3106200'];
    $r = new NfeRequest($identificacao(65), $emitente, $destinatarioCpf, [item(1, $icmsCst00, $pisNt, $cofinsNt)], $pagamentos, $totais, $entrega);
    $pend = $mapper->pendencias($r);
    if (!array_filter($pend, fn ($p) => str_contains($p, 'NFC-e não aceita'))) throw new \RuntimeException('pendência de entrega não detectada');
});

$verifica('CST sem suporte (10) gera pendência com a lista de situações aceitas', function () use ($mapper, $emitente, $identificacao, $pagamentos, $totais, $pisNt, $cofinsNt) {
    $icms10 = ['tipo' => 'CST', 'situacao' => '10', 'aliquota' => '18.0000', 'base' => '3.56', 'valor' => '0.64'];
    $r = new NfeRequest($identificacao(55), $emitente, null, [item(1, $icms10, $pisNt, $cofinsNt)], $pagamentos, $totais);
    $pend = $mapper->pendencias($r);
    if (!array_filter($pend, fn ($p) => str_contains($p, 'CST 10'))) throw new \RuntimeException('CST 10 não foi recusado');
});

echo sprintf("\n%d de %d testes passaram.\n", $total - $falhas, $total);
@array_map('unlink', glob($dir.'/*') ?: []);
@rmdir($dir);
exit($falhas === 0 ? 0 : 1);
