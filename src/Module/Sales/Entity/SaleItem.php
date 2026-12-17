<?php
namespace App\Module\Sales\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'venda_item')]
class SaleItem
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column] private ?int $id = null;
    #[ORM\ManyToOne(targetEntity: Sale::class)]
    #[ORM\JoinColumn(name: 'venda_id', nullable: false, onDelete: 'CASCADE')]
    private Sale $venda;
    #[ORM\Column] private int $produtoId;
    #[ORM\Column(length: 160)] private string $descricao;
    #[ORM\Column(type: 'decimal', precision: 12, scale: 3)] private string $quantidade;
    #[ORM\Column(type: 'decimal', precision: 12, scale: 2)] private string $precoUnitario;
    #[ORM\Column(type: 'decimal', precision: 12, scale: 2)] private string $total;
    public function setVenda(Sale $v): self { $this->venda = $v; return $this; }
    public function setProdutoId(int $v): self { $this->produtoId = $v; return $this; }
    public function setDescricao(string $v): self { $this->descricao = $v; return $this; }
    public function setQuantidade(string $v): self { $this->quantidade = $v; return $this; }
    public function setPrecoUnitario(string $v): self { $this->precoUnitario = $v; return $this; }
    public function setTotal(string $v): self { $this->total = $v; return $this; }

    public function getProdutoId(): int { return $this->produtoId; }
    public function getDescricao(): string { return $this->descricao; }
    public function getQuantidade(): string { return $this->quantidade; }
    public function getPrecoUnitario(): string { return $this->precoUnitario; }
    public function getTotal(): string { return $this->total; }
}
