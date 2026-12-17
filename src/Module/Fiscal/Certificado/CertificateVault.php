<?php
declare(strict_types=1);

namespace App\Module\Fiscal\Certificado;

use App\Module\Establishment\Entity\EstablishmentSetting;
use Doctrine\ORM\EntityManagerInterface;
use NFePHP\Common\Certificate;

/**
 * Guarda e abre o certificado A1 de cada estabelecimento.
 *
 * - guardar(): valida o PFX (senha, validade, CNPJ) e grava o conteúdo cifrado.
 * - abrir(): decifra só no momento do uso e devolve o certificado em memória.
 *   Nada é gravado em disco nem registrado em log. O chamador deve descartar a referência ao fim do envio.
 */
final class CertificateVault
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly CertificateCipher $cifra,
    ) {}

    public function status(int $tenant): ?EstablishmentCertificate
    {
        return $this->em->find(EstablishmentCertificate::class, $tenant);
    }

    /** @throws \DomainException quando o arquivo, a senha, a validade ou o CNPJ não são aceitos */
    public function guardar(int $tenant, string $pfx, string $senha, int $usuario, ?string $cnpjEmitente): EstablishmentCertificate
    {
        $dados = [];
        if (!openssl_pkcs12_read($pfx, $dados, $senha) || empty($dados['cert'])) {
            throw new \DomainException('Certificado inválido ou senha incorreta.');
        }
        $x509 = openssl_x509_parse($dados['cert']);
        $validoAte = (new \DateTimeImmutable())->setTimestamp((int) ($x509['validTo_time_t'] ?? 0));
        if ($validoAte <= new \DateTimeImmutable()) {
            throw new \DomainException('O certificado está vencido desde '.$validoAte->format('d/m/Y').'.');
        }

        $certificado = Certificate::readPfx($pfx, $senha);
        $cnpj = (string) $certificado->getCnpj();
        if ($cnpj === '') {
            throw new \DomainException('O certificado não tem CNPJ (padrão ICP-Brasil). Para emitir NF-e é preciso certificado de pessoa jurídica.');
        }
        if ($cnpjEmitente !== null && $cnpjEmitente !== '' && $cnpj !== $cnpjEmitente) {
            throw new \DomainException('O CNPJ do certificado ('.$cnpj.') é diferente do CNPJ do emitente configurado ('.$cnpjEmitente.').');
        }

        $payload = json_encode(['pfx' => base64_encode($pfx), 'senha' => $senha], JSON_THROW_ON_ERROR);
        $blob = $this->cifra->cifrar($payload, $this->contexto($tenant));
        unset($dados, $payload);

        $entidade = $this->em->find(EstablishmentCertificate::class, $tenant) ?? new EstablishmentCertificate($tenant);
        $entidade->registrarEnvio(
            $cnpj,
            (string) ($x509['subject']['CN'] ?? 'Certificado'),
            $validoAte,
            (string) openssl_x509_fingerprint($dados['cert'], 'sha256'),
            $blob,
            $usuario
        );
        $this->em->persist($entidade);
        $this->em->flush();

        return $entidade;
    }

    /** Decifra e devolve o certificado para um único envio. */
    public function abrir(int $tenant): Certificate
    {
        $entidade = $this->status($tenant) ?? throw new \DomainException('Nenhum certificado digital cadastrado para este estabelecimento.');
        $json = $this->cifra->decifrar($entidade->getConteudoCifrado(), $this->contexto($tenant));
        $dados = json_decode($json, true, 4, JSON_THROW_ON_ERROR);
        $pfx = base64_decode((string) $dados['pfx'], true);
        if ($pfx === false) {
            throw new \RuntimeException('Certificado armazenado em formato inválido.');
        }

        return Certificate::readPfx($pfx, (string) $dados['senha']);
    }

    public function remover(int $tenant): void
    {
        $entidade = $this->status($tenant);
        if ($entidade !== null) {
            $this->em->remove($entidade);
            $this->em->flush();
        }
    }

    public function guardarCsc(int $tenant, string $cscId, string $cscToken): void
    {
        $setting = $this->em->find(EstablishmentSetting::class, $tenant)
            ?? (new EstablishmentSetting())->setEstabelecimentoId($tenant);
        $setting->setCscId($cscId)->setCscCifrado($this->cifra->cifrar($cscToken, 'csc:'.$tenant));
        $this->em->persist($setting);
        $this->em->flush();
    }

    /** @return array{id: string, token: string}|null */
    public function csc(int $tenant): ?array
    {
        $setting = $this->em->find(EstablishmentSetting::class, $tenant);
        if ($setting === null || $setting->getCscCifrado() === null || $setting->getCscId() === null) {
            return null;
        }

        return ['id' => $setting->getCscId(), 'token' => $this->cifra->decifrar($setting->getCscCifrado(), 'csc:'.$tenant)];
    }

    private function contexto(int $tenant): string
    {
        return 'certificado:'.$tenant;
    }
}
