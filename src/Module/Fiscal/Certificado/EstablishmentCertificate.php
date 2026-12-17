<?php
declare(strict_types=1);

namespace App\Module\Fiscal\Certificado;

use Doctrine\ORM\Mapping as ORM;

/** Certificado A1 do estabelecimento. Um por estabelecimento; o conteúdo fica cifrado. */
#[ORM\Entity]
#[ORM\Table(name: 'estabelecimento_certificado')]
class EstablishmentCertificate
{
    #[ORM\Id, ORM\Column(name: 'estabelecimento_id')] private int $estabelecimentoId;
    #[ORM\Column(length: 14, nullable: true)] private ?string $cnpj = null;
    #[ORM\Column(length: 160)] private string $titular = '';
    #[ORM\Column(name: 'valido_ate')] private \DateTimeImmutable $validoAte;
    #[ORM\Column(name: 'impressao_digital', length: 64)] private string $impressaoDigital = '';
    #[ORM\Column(name: 'conteudo_cifrado', type: 'blob')] private string $conteudoCifrado = '';
    #[ORM\Column(name: 'versao_chave', type: 'smallint', options: ['default' => 1])] private int $versaoChave = 1;
    #[ORM\Column(name: 'atualizado_em')] private \DateTimeImmutable $atualizadoEm;
    #[ORM\Column(name: 'atualizado_por', nullable: true)] private ?int $atualizadoPor = null;

    public function __construct(int $estabelecimentoId)
    {
        $this->estabelecimentoId = $estabelecimentoId;
        $this->validoAte = new \DateTimeImmutable();
        $this->atualizadoEm = new \DateTimeImmutable();
    }

    public function getEstabelecimentoId(): int { return $this->estabelecimentoId; }
    public function getCnpj(): ?string { return $this->cnpj; }
    public function getTitular(): string { return $this->titular; }
    public function getValidoAte(): \DateTimeImmutable { return $this->validoAte; }
    public function getImpressaoDigital(): string { return $this->impressaoDigital; }
    public function getConteudoCifrado(): string { return $this->conteudoCifrado; }
    public function getAtualizadoEm(): \DateTimeImmutable { return $this->atualizadoEm; }

    public function registrarEnvio(string $cnpj, string $titular, \DateTimeImmutable $validoAte, string $impressao, string $conteudoCifrado, int $usuario): self
    {
        $this->cnpj = $cnpj;
        $this->titular = mb_substr($titular, 0, 160);
        $this->validoAte = $validoAte;
        $this->impressaoDigital = $impressao;
        $this->conteudoCifrado = $conteudoCifrado;
        $this->atualizadoEm = new \DateTimeImmutable();
        $this->atualizadoPor = $usuario;

        return $this;
    }
}
