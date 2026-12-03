<?php
namespace App\Module\Customer\Entity;

use Doctrine\ORM\Mapping as ORM;
use App\Module\Shared\Entity\TenantAwareEntity;

#[ORM\Entity(repositoryClass: \App\Module\Customer\Repository\CustomerRepository::class)]
#[ORM\Table(name: 'cliente')]
class Customer
{
    use TenantAwareEntity;
    #[ORM\Id, ORM\GeneratedValue, ORM\Column] private ?int $id = null;
    #[ORM\Column(length: 160)] private string $nome;
    #[ORM\Column(length: 14, unique: false)] private string $cpf;
    #[ORM\Column(length: 30, nullable: true)] private ?string $telefone = null;
    #[ORM\Column(length: 180, nullable: true)] private ?string $email = null;
    #[ORM\Column(length: 255, nullable: true)] private ?string $passwordHash = null;
    #[ORM\Column] private bool $ativo = true;
    public function getId(): ?int { return $this->id; }
    public function getNome(): string { return $this->nome; }
    public function setNome(string $v): self { $this->nome = $v; return $this; }
    public function getCpf(): string { return $this->cpf; }
    public function setCpf(string $v): self { $this->cpf = $v; return $this; }
    public function getTelefone(): ?string { return $this->telefone; }
    public function setTelefone(?string $v): self { $this->telefone = $v; return $this; }
    public function getEmail(): ?string { return $this->email; }
    public function setEmail(?string $v): self { $this->email = $v; return $this; }
    public function getPasswordHash(): ?string { return $this->passwordHash; }
    public function setPasswordHash(?string $v): self { $this->passwordHash = $v; return $this; }
    public function isAtivo(): bool { return $this->ativo; }
    public function setAtivo(bool $v): self { $this->ativo = $v; return $this; }
}
