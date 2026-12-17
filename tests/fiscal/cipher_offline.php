<?php
// Testes offline da cifragem do certificado (AES-256-GCM). Uso: php tests/fiscal/cipher_offline.php
namespace Symfony\Component\DependencyInjection\Attribute {
    #[\Attribute(\Attribute::TARGET_PARAMETER)]
    final class Autowire { public function __construct(public ?string $value = null) {} }
}
namespace {
require __DIR__.'/../../src/Module/Fiscal/Certificado/CertificateCipher.php';
use App\Module\Fiscal\Certificado\CertificateCipher;

$chave = base64_encode(random_bytes(32));
$c = new CertificateCipher($chave);
$falhas = 0; $total = 0;
$ok = function (string $n, bool $v) use (&$falhas, &$total) { $total++; echo ($v ? 'ok    ' : 'FALHA ').$n."\n"; if (!$v) $falhas++; };

$segredo = random_bytes(2000);
$blob = $c->cifrar($segredo, 'certificado:7');
$ok('roundtrip devolve o mesmo conteúdo', $c->decifrar($blob, 'certificado:7') === $segredo);
$ok('texto cifrado difere do original', $blob !== $segredo && !str_contains($blob, substr($segredo, 0, 32)));
$ok('mesmo texto cifra diferente (IV aleatório)', $c->cifrar('x', 'certificado:7') !== $c->cifrar('x', 'certificado:7'));
try { $c->decifrar($blob, 'certificado:8'); $ok('contexto de outro estabelecimento é recusado', false); }
catch (\RuntimeException $e) { $ok('contexto de outro estabelecimento é recusado', true); }
$adulterado = $blob; $adulterado[strlen($adulterado) - 1] = chr(ord($adulterado[strlen($adulterado) - 1]) ^ 1);
try { $c->decifrar($adulterado, 'certificado:7'); $ok('dado adulterado é recusado (tag GCM)', false); }
catch (\RuntimeException $e) { $ok('dado adulterado é recusado (tag GCM)', true); }
$outraChave = new CertificateCipher(base64_encode(random_bytes(32)));
try { $outraChave->decifrar($blob, 'certificado:7'); $ok('chave diferente não decifra', false); }
catch (\RuntimeException $e) { $ok('chave diferente não decifra', true); }
try { (new CertificateCipher(''))->cifrar('x', 'c'); $ok('chave ausente gera erro claro', false); }
catch (\RuntimeException $e) { $ok('chave ausente gera erro claro', str_contains($e->getMessage(), 'APP_CERT_KEY')); }
echo "\n$total testes, falhas=$falhas\n";
exit($falhas ? 1 : 0);
}
