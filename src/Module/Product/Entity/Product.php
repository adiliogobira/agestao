<?php
namespace App\Module\Product\Entity;

use Doctrine\ORM\Mapping as ORM;
use App\Module\Shared\Entity\TenantAwareEntity;

#[ORM\Entity(repositoryClass: \App\Module\Product\Repository\ProductRepository::class)]
#[ORM\Table(name: 'produto')]
class Product
{
    use TenantAwareEntity;
    #[ORM\Id, ORM\GeneratedValue, ORM\Column] private ?int $id = null;
    #[ORM\Column(length: 160)] private string $nome;
    #[ORM\Column(length: 60, nullable: true)] private ?string $sku = null;
    #[ORM\Column(length: 14, nullable: true)] private ?string $ean = null;
    #[ORM\Column(type: 'decimal', precision: 12, scale: 2)] private string $preco = '0.00';
    #[ORM\Column(type: 'decimal', precision: 12, scale: 2)] private string $custo = '0.00';
    #[ORM\Column(type: 'decimal', precision: 7, scale: 4)] private string $aliquota = '0.0000';
    #[ORM\Column(type: 'decimal', precision: 12, scale: 3)] private string $estoque = '0.000';
    #[ORM\Column(length: 30, nullable: true)] private ?string $cfop = null;
    #[ORM\Column] private bool $ativo = true;
    #[ORM\Column(nullable: true)] private ?int $categoriaId = null;
    public function getId(): ?int { return $this->id; }
    public function getNome(): string { return $this->nome; }
    public function setNome(string $v): self { $this->nome = $v; return $this; }
    public function getSku(): ?string { return $this->sku; }
    public function setSku(?string $v): self { $this->sku = $v; return $this; }
    public function getEan(): ?string { return $this->ean; }
    public function setEan(?string $v): self { $this->ean = $v; return $this; }
    public function getPreco(): string { return $this->preco; }
    public function setPreco(string $v): self { $this->preco = $v; return $this; }
    public function getCusto(): string { return $this->custo; }
    public function setCusto(string $v): self { $this->custo = $v; return $this; }
    public function getAliquota(): string { return $this->aliquota; }
    public function setAliquota(string $v): self { $this->aliquota = $v; return $this; }
    public function getEstoque(): string { return $this->estoque; }
    public function setEstoque(string $v): self { $this->estoque = $v; return $this; }
    public function getCfop(): ?string { return $this->cfop; }
    public function setCfop(?string $v): self { $this->cfop = $v; return $this; }
    public function isAtivo(): bool { return $this->ativo; }
    public function setAtivo(bool $v): self { $this->ativo = $v; return $this; }
    public function getCategoriaId(): ?int { return $this->categoriaId; }
    public function setCategoriaId(?int $v): self { $this->categoriaId = $v; return $this; }
}
