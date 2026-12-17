<?php
namespace App\Module\Cashier\Entity;

use Doctrine\ORM\Mapping as ORM;
use App\Module\Shared\Entity\TenantAwareEntity;
use App\Module\Sales\Entity\Sale;

#[ORM\Entity]
#[ORM\Table(name: 'caixa_movimentacao')]
class CashMovement
{
    use TenantAwareEntity;
    #[ORM\Id, ORM\GeneratedValue, ORM\Column] private ?int $id = null;
    #[ORM\Column] private \DateTimeImmutable $ocorridaEm;
    #[ORM\Column(length: 20)] private string $tipo;
    #[ORM\Column(length: 30)] private string $origem;
    #[ORM\Column(type: 'decimal', precision: 12, scale: 2)] private string $valor;
    #[ORM\Column(length: 255)] private string $descricao;

    /** Venda que originou a movimentação (nula para movimentações avulsas do caixa). */
    #[ORM\ManyToOne(targetEntity: Sale::class)]
    #[ORM\JoinColumn(name: 'venda_id', nullable: true, onDelete: 'SET NULL')]
    private ?Sale $venda = null;

    public function getId(): ?int { return $this->id; }
    public function setOcorridaEm(\DateTimeImmutable $v): self { $this->ocorridaEm = $v; return $this; }
    public function setTipo(string $v): self { $this->tipo = $v; return $this; }
    public function setOrigem(string $v): self { $this->origem = $v; return $this; }
    public function setValor(string $v): self { $this->valor = $v; return $this; }
    public function setDescricao(string $v): self { $this->descricao = $v; return $this; }
    public function getVenda(): ?Sale { return $this->venda; }
    public function setVenda(?Sale $v): self { $this->venda = $v; return $this; }
}
