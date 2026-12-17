<?php
namespace App\Module\Security\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;

#[ORM\Entity]
#[ORM\Table(name: 'usuario')]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;
    #[ORM\Column(length: 180, unique: true)]
    private string $email;
    #[ORM\Column]
    private string $password;
    #[ORM\Column(type: 'json')]
    private array $roles = ['ROLE_USER'];
    #[ORM\Column(name: 'estabelecimento_id')]
    private int $estabelecimentoId;
    #[ORM\Column(length: 120)]
    private string $nome;
    #[ORM\Column(options: ['default' => true])]
    private bool $ativo = true;

    #[ORM\Column(name: 'status_usuario', length: 30, options: ['default' => 'ACTIVE'])]
    private string $statusUsuario = 'ACTIVE';

    public function __construct(?string $email = null, ?string $nome = null, ?int $estabelecimentoId = null)
    {
        if ($email !== null) $this->email = mb_strtolower(trim($email));
        if ($nome !== null) $this->nome = trim($nome);
        if ($estabelecimentoId !== null) $this->estabelecimentoId = $estabelecimentoId;
    }

    public function getId(): ?int { return $this->id; }
    public function getUserIdentifier(): string { return $this->email; }
    public function getUsername(): string { return $this->email; }
    public function getPassword(): string { return $this->password; }
    public function setPassword(string $password): self { $this->password = $password; return $this; }
    public function getRoles(): array { return array_unique([...$this->roles, 'ROLE_USER']); }
    public function setRoles(array $roles): self { $this->roles = $roles; return $this; }
    public function eraseCredentials(): void {}
    public function getEstabelecimentoId(): int { return $this->estabelecimentoId; }
    public function setEstabelecimentoId(int $id): self { $this->estabelecimentoId = $id; return $this; }
    public function getNome(): string { return $this->nome; }
    public function setNome(string $nome): self { $this->nome = $nome; return $this; }
    public function isAtivo(): bool { return $this->ativo; }
    public function setAtivo(bool $ativo): self { $this->ativo = $ativo; return $this; }
    public function getStatusUsuario(): string { return $this->statusUsuario; }
    public function setStatusUsuario(string $status): self { $this->statusUsuario = $status; return $this; }
}
