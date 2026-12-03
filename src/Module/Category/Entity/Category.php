<?php
namespace App\Module\Category\Entity;

use Doctrine\ORM\Mapping as ORM;
use App\Module\Shared\Entity\TenantAwareEntity;

#[ORM\Entity(repositoryClass: \App\Module\Category\Repository\CategoryRepository::class)]
#[ORM\Table(name: 'categoria')]
class Category
{
    use TenantAwareEntity;
    #[ORM\Id, ORM\GeneratedValue, ORM\Column] private ?int $id = null;
    #[ORM\Column(length: 100)] private string $nome;
    #[ORM\Column] private bool $ativo = true;
    public function getId(): ?int { return $this->id; }
    public function getNome(): string { return $this->nome; }
    public function setNome(string $v): self { $this->nome = $v; return $this; }
    public function isAtivo(): bool { return $this->ativo; }
    public function setAtivo(bool $v): self { $this->ativo = $v; return $this; }
}
