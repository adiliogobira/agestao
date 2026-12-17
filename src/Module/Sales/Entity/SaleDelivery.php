<?php
namespace App\Module\Sales\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Endereço de entrega copiado para a venda no momento do fechamento. */
#[ORM\Entity]
#[ORM\Table(name: 'venda_entrega')]
class SaleDelivery
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column] private ?int $id = null;
    #[ORM\ManyToOne(targetEntity: Sale::class)]
    #[ORM\JoinColumn(name: 'venda_id', nullable: false, onDelete: 'CASCADE')]
    private Sale $venda;
    #[ORM\Column(length: 9)] private string $cep;
    #[ORM\Column(length: 160)] private string $logradouro;
    #[ORM\Column(length: 20)] private string $numero;
    #[ORM\Column(length: 100, nullable: true)] private ?string $complemento = null;
    #[ORM\Column(length: 100)] private string $bairro;
    #[ORM\Column(length: 100)] private string $cidade;
    #[ORM\Column(length: 2)] private string $uf;
    public function getId(): ?int { return $this->id; }
    public function setVenda(Sale $v): self { $this->venda = $v; return $this; }
    public function setCep(string $v): self { $this->cep = $v; return $this; }
    public function setLogradouro(string $v): self { $this->logradouro = $v; return $this; }
    public function setNumero(string $v): self { $this->numero = $v; return $this; }
    public function setComplemento(?string $v): self { $this->complemento = $v; return $this; }
    public function setBairro(string $v): self { $this->bairro = $v; return $this; }
    public function setCidade(string $v): self { $this->cidade = $v; return $this; }
    public function setUf(string $v): self { $this->uf = $v; return $this; }
}
