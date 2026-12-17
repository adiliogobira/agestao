<?php

declare(strict_types=1);

namespace App\Module\Platform\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;

#[ORM\Entity]
#[ORM\Table(name: 'platform_user')]
#[ORM\UniqueConstraint(name: 'UNIQ_PLATFORM_USER_EMAIL', columns: ['email'])]
class PlatformUser implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180)]
    private string $email;

    #[ORM\Column(length: 255)]
    private string $password;

    #[ORM\Column(type: 'json')]
    private array $roles = ['ROLE_SUPER_ADMIN'];

    #[ORM\Column(length: 120)]
    private string $nome;

    #[ORM\Column(options: ['default' => true])]
    private bool $ativo = true;

    #[ORM\Column(name: 'criado_em', type: 'datetime_immutable')]
    private \DateTimeImmutable $criadoEm;

    public function __construct(string $email, string $nome)
    {
        $this->email = mb_strtolower(trim($email));
        $this->nome = trim($nome);
        $this->criadoEm = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getEmail(): string { return $this->email; }
    public function setEmail(string $email): self { $this->email = mb_strtolower(trim($email)); return $this; }
    public function getNome(): string { return $this->nome; }
    public function setNome(string $nome): self { $this->nome = trim($nome); return $this; }
    public function getPassword(): ?string { return $this->password; }
    public function setPassword(string $password): self { $this->password = $password; return $this; }
    public function getUserIdentifier(): string { return $this->email; }
    public function getRoles(): array { return array_values(array_unique([...$this->roles, 'ROLE_SUPER_ADMIN'])); }
    public function setRoles(array $roles): self { $this->roles = $roles; return $this; }
    public function isAtivo(): bool { return $this->ativo; }
    public function setAtivo(bool $ativo): self { $this->ativo = $ativo; return $this; }
    public function getCriadoEm(): \DateTimeImmutable { return $this->criadoEm; }
    public function eraseCredentials(): void {}
}
