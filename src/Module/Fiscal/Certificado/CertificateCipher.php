<?php
declare(strict_types=1);

namespace App\Module\Fiscal\Certificado;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Cifra e decifra dados sensíveis (certificado A1, senha, CSC) com AES-256-GCM.
 *
 * Formato do blob: versão (1 byte) | IV (12) | tag (16) | texto cifrado.
 * O "contexto" (ex.: "certificado:7") é autenticado como AAD: um blob copiado para outro
 * estabelecimento não decifra, mesmo com a chave correta.
 *
 * A chave vem de APP_CERT_KEY (32 bytes em base64). Ela nunca é gravada no banco.
 */
final class CertificateCipher
{
    private const METODO = 'aes-256-gcm';
    private const VERSAO = "\x01";
    private const TAM_IV = 12;
    private const TAM_TAG = 16;

    private ?string $chave = null;

    public function __construct(#[Autowire('%env(default:cert_key_default:APP_CERT_KEY)%')] private readonly string $chaveBase64)
    {
    }

    /** Valida a chave só quando um dado sensível precisa ser cifrado ou decifrado. */
    private function chave(): string
    {
        if ($this->chave !== null) {
            return $this->chave;
        }
        $chave = base64_decode($this->chaveBase64, true);
        if ($chave === false || strlen($chave) !== 32) {
            throw new \RuntimeException('APP_CERT_KEY ausente ou inválida: informe 32 bytes em base64 (gere com: openssl rand -base64 32).');
        }

        return $this->chave = $chave;
    }

    public function cifrar(string $texto, string $contexto): string
    {
        $iv = random_bytes(self::TAM_IV);
        $tag = '';
        $cifrado = openssl_encrypt($texto, self::METODO, $this->chave(), OPENSSL_RAW_DATA, $iv, $tag, $contexto, self::TAM_TAG);
        if ($cifrado === false) {
            throw new \RuntimeException('Falha ao cifrar os dados.');
        }

        return self::VERSAO.$iv.$tag.$cifrado;
    }

    public function decifrar(string $blob, string $contexto): string
    {
        if (strlen($blob) <= 1 + self::TAM_IV + self::TAM_TAG || $blob[0] !== self::VERSAO) {
            throw new \RuntimeException('Dados cifrados em formato inválido.');
        }
        $iv = substr($blob, 1, self::TAM_IV);
        $tag = substr($blob, 1 + self::TAM_IV, self::TAM_TAG);
        $cifrado = substr($blob, 1 + self::TAM_IV + self::TAM_TAG);

        $texto = openssl_decrypt($cifrado, self::METODO, $this->chave(), OPENSSL_RAW_DATA, $iv, $tag, $contexto);
        if ($texto === false) {
            throw new \RuntimeException('Não foi possível decifrar: chave ou vínculo do estabelecimento incorretos.');
        }

        return $texto;
    }
}
