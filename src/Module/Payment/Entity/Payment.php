<?php
namespace App\Module\Payment\Entity;

use Doctrine\ORM\Mapping as ORM;
use App\Module\Sales\Entity\Sale;

#[ORM\Entity]
#[ORM\Table(name: 'venda_pagamento')]
class Payment
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column] private ?int $id = null;
    #[ORM\ManyToOne(targetEntity: Sale::class)]
    #[ORM\JoinColumn(name: 'venda_id', nullable: false, onDelete: 'CASCADE')]
    private Sale $venda;
    #[ORM\Column(length: 20)] private string $forma;
    #[ORM\Column(type: 'decimal', precision: 12, scale: 2)] private string $valor;
    #[ORM\Column(length: 30)] private string $status = 'CONFIRMADO';
    public function setVenda(Sale $v): self { $this->venda = $v; return $this; }
    public function setForma(string $v): self { $this->forma = $v; return $this; }
    public function setValor(string $v): self { $this->valor = $v; return $this; }
    public function setStatus(string $v): self { $this->status = $v; return $this; }

    public function getForma(): string { return $this->forma; }
    public function getValor(): string { return $this->valor; }
}
