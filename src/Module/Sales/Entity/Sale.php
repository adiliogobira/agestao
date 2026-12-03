<?php
namespace App\Module\Sales\Entity;

use Doctrine\ORM\Mapping as ORM;
use App\Module\Shared\Entity\TenantAwareEntity;

#[ORM\Entity]
#[ORM\Table(name: 'venda')]
class Sale
{
    use TenantAwareEntity;
    #[ORM\Id, ORM\GeneratedValue, ORM\Column] private ?int $id = null;
    #[ORM\Column(length: 30, unique: true)] private string $numero;
    #[ORM\Column] private \DateTimeImmutable $criadaEm;
    #[ORM\Column(length: 20)] private string $status = 'CONCLUIDA';
    #[ORM\Column(type: 'decimal', precision: 12, scale: 2)] private string $subtotal = '0.00';
    #[ORM\Column(type: 'decimal', precision: 12, scale: 2)] private string $desconto = '0.00';
    #[ORM\Column(type: 'decimal', precision: 12, scale: 2)] private string $total = '0.00';
    #[ORM\Column(nullable: true)] private ?int $clienteId = null;
    #[ORM\Column] private int $usuarioId;
    public function getId(): ?int { return $this->id; }
    public function getNumero(): string { return $this->numero; }
    public function setNumero(string $v): self { $this->numero = $v; return $this; }
    public function getCriadaEm(): \DateTimeImmutable { return $this->criadaEm; }
    public function setCriadaEm(\DateTimeImmutable $v): self { $this->criadaEm = $v; return $this; }
    public function getStatus(): string { return $this->status; }
    public function setStatus(string $v): self { $this->status = $v; return $this; }
    public function getSubtotal(): string { return $this->subtotal; }
    public function setSubtotal(string $v): self { $this->subtotal = $v; return $this; }
    public function getDesconto(): string { return $this->desconto; }
    public function setDesconto(string $v): self { $this->desconto = $v; return $this; }
    public function getTotal(): string { return $this->total; }
    public function setTotal(string $v): self { $this->total = $v; return $this; }
    public function getClienteId(): ?int { return $this->clienteId; }
    public function setClienteId(?int $v): self { $this->clienteId = $v; return $this; }
    public function getUsuarioId(): int { return $this->usuarioId; }
    public function setUsuarioId(int $v): self { $this->usuarioId = $v; return $this; }
}
