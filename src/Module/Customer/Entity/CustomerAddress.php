<?php
namespace App\Module\Customer\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'cliente_endereco')]
class CustomerAddress
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column] private ?int $id = null;
    #[ORM\ManyToOne(targetEntity: Customer::class, inversedBy: 'enderecos')]
    #[ORM\JoinColumn(name: 'cliente_id', nullable: false, onDelete: 'CASCADE')]
    private Customer $cliente;
    #[ORM\Column(length: 30)] private string $tipo = 'ENTREGA';
    #[ORM\Column(length: 160)] private string $logradouro;
    #[ORM\Column(length: 20)] private string $numero;
    #[ORM\Column(length: 100, nullable: true)] private ?string $complemento = null;
    #[ORM\Column(length: 100)] private string $bairro;
    #[ORM\Column(length: 100)] private string $cidade;
    #[ORM\Column(length: 2)] private string $uf;
    #[ORM\Column(length: 9)] private string $cep;
    public function getId(): ?int { return $this->id; }
    public function getCliente(): Customer { return $this->cliente; }
    public function setCliente(Customer $v): self { $this->cliente = $v; return $this; }
    public function getTipo(): string { return $this->tipo; }
    public function setTipo(string $v): self { $this->tipo = $v; return $this; }
    public function getLogradouro(): string { return $this->logradouro; }
    public function setLogradouro(string $v): self { $this->logradouro = $v; return $this; }
    public function getNumero(): string { return $this->numero; }
    public function setNumero(string $v): self { $this->numero = $v; return $this; }
    public function getComplemento(): ?string { return $this->complemento; }
    public function setComplemento(?string $v): self { $this->complemento = $v; return $this; }
    public function getBairro(): string { return $this->bairro; }
    public function setBairro(string $v): self { $this->bairro = $v; return $this; }
    public function getCidade(): string { return $this->cidade; }
    public function setCidade(string $v): self { $this->cidade = $v; return $this; }
    public function getUf(): string { return $this->uf; }
    public function setUf(string $v): self { $this->uf = $v; return $this; }
    public function getCep(): string { return $this->cep; }
    public function setCep(string $v): self { $this->cep = $v; return $this; }

    /** Endereço em uma linha, para exibição no PDV. */
    public function getLinhaFormatada(): string
    {
        $complemento = $this->complemento ? ' ('.$this->complemento.')' : '';
        return sprintf('%s, %s%s — %s, %s/%s', $this->logradouro, $this->numero, $complemento, $this->bairro, $this->cidade, $this->uf);
    }
}
