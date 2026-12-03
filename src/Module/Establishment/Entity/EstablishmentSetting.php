<?php
namespace App\Module\Establishment\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'estabelecimento_configuracao')]
class EstablishmentSetting
{
    #[ORM\Id, ORM\Column(name: 'estabelecimento_id')] private int $estabelecimentoId;
    #[ORM\Column(type: 'decimal', precision: 7, scale: 4, nullable: true)] private ?string $aliquotaGlobal = null;
    #[ORM\Column(length: 18, nullable: true)] private ?string $cnpj = null;
    #[ORM\Column(length: 160, nullable: true)] private ?string $razaoSocial = null;
    #[ORM\Column(length: 180, nullable: true)] private ?string $emailContabilidade = null;
    public function getEstabelecimentoId(): int { return $this->estabelecimentoId; }
    public function setEstabelecimentoId(int $v): self { $this->estabelecimentoId = $v; return $this; }
    public function getAliquotaGlobal(): ?string { return $this->aliquotaGlobal; }
    public function setAliquotaGlobal(?string $v): self { $this->aliquotaGlobal = $v; return $this; }
    public function getCnpj(): ?string { return $this->cnpj; }
    public function setCnpj(?string $v): self { $this->cnpj = $v; return $this; }
    public function getRazaoSocial(): ?string { return $this->razaoSocial; }
    public function setRazaoSocial(?string $v): self { $this->razaoSocial = $v; return $this; }
    public function getEmailContabilidade(): ?string { return $this->emailContabilidade; }
    public function setEmailContabilidade(?string $v): self { $this->emailContabilidade = $v; return $this; }
}
