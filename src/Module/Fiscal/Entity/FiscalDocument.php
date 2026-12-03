<?php
namespace App\Module\Fiscal\Entity;

use Doctrine\ORM\Mapping as ORM;
use App\Module\Shared\Entity\TenantAwareEntity;

#[ORM\Entity]
#[ORM\Table(name: 'documento_fiscal')]
class FiscalDocument
{
    use TenantAwareEntity;
    #[ORM\Id, ORM\GeneratedValue, ORM\Column] private ?int $id = null;
    #[ORM\Column(nullable: true)] private ?int $vendaId = null;
    #[ORM\Column(length: 10)] private string $modelo = '55';
    #[ORM\Column(length: 30)] private string $status = 'RASCUNHO';
    #[ORM\Column(length: 255, nullable: true)] private ?string $xmlPath = null;
    #[ORM\Column(length: 100, nullable: true)] private ?string $chave = null;
    #[ORM\Column] private \DateTimeImmutable $criadoEm;
    public function getId(): ?int { return $this->id; }
    public function setEstabelecimentoId(int $v): static { $this->estabelecimentoId = $v; return $this; }
    public function setVendaId(?int $v): self { $this->vendaId = $v; return $this; }
    public function setModelo(string $v): self { $this->modelo = $v; return $this; }
    public function setStatus(string $v): self { $this->status = $v; return $this; }
    public function setXmlPath(?string $v): self { $this->xmlPath = $v; return $this; }
    public function setCriadoEm(\DateTimeImmutable $v): self { $this->criadoEm = $v; return $this; }
}
