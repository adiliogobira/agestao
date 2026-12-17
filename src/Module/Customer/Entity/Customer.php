<?php
namespace App\Module\Customer\Entity;

use App\Module\Customer\Repository\CustomerRepository;
use App\Module\Shared\Entity\TenantAwareEntity;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: CustomerRepository::class)]
#[ORM\Table(name: 'cliente', uniqueConstraints: [
    ['name' => 'UNIQ_CLIENTE_TENANT_CPF', 'columns' => ['estabelecimento_id', 'cpf']],
])]
class Customer
{
    use TenantAwareEntity;

    #[ORM\Id, ORM\GeneratedValue, ORM\Column] private ?int $id = null;
    #[ORM\Column(length: 160)] private string $nome = '';
    #[ORM\Column(length: 14)] private string $cpf = '';
    #[ORM\Column(length: 20, nullable: true)] private ?string $rg = null;
    #[ORM\Column(name: 'data_nascimento', type: 'date_immutable', nullable: true)] private ?\DateTimeImmutable $dataNascimento = null;
    #[ORM\Column(length: 30, nullable: true)] private ?string $telefone = null;
    #[ORM\Column(length: 180, nullable: true)] private ?string $email = null;
    #[ORM\Column(name: 'receber_email')] private bool $receberEmail = true;
    #[ORM\Column(length: 255, nullable: true)] private ?string $passwordHash = null;
    #[ORM\Column] private bool $ativo = true;

    /** @var Collection<int, CustomerAddress> */
    #[ORM\OneToMany(targetEntity: CustomerAddress::class, mappedBy: 'cliente', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $enderecos;

    public function __construct()
    {
        $this->enderecos = new ArrayCollection();
    }

    public function getId(): ?int { return $this->id; }

    public function getNome(): string { return $this->nome; }
    public function setNome(string $v): self { $this->nome = $v; return $this; }

    public function getCpf(): string { return $this->cpf; }
    public function setCpf(string $v): self { $this->cpf = $v; return $this; }

    /** CPF com máscara para exibição (000.000.000-00). */
    public function getCpfFormatado(): string
    {
        if (strlen($this->cpf) !== 11) return $this->cpf;
        return sprintf('%s.%s.%s-%s', substr($this->cpf, 0, 3), substr($this->cpf, 3, 3), substr($this->cpf, 6, 3), substr($this->cpf, 9, 2));
    }

    public function getRg(): ?string { return $this->rg; }
    public function setRg(?string $v): self { $this->rg = $v; return $this; }

    public function getDataNascimento(): ?\DateTimeImmutable { return $this->dataNascimento; }
    public function setDataNascimento(?\DateTimeImmutable $v): self { $this->dataNascimento = $v; return $this; }

    public function getTelefone(): ?string { return $this->telefone; }
    public function setTelefone(?string $v): self { $this->telefone = $v; return $this; }

    /** Telefone com máscara para exibição: (11) 91234-5678 ou (11) 1234-5678. */
    public function getTelefoneFormatado(): ?string
    {
        $d = (string) $this->telefone;
        if (strlen($d) === 11) return sprintf('(%s) %s-%s', substr($d, 0, 2), substr($d, 2, 5), substr($d, 7));
        if (strlen($d) === 10) return sprintf('(%s) %s-%s', substr($d, 0, 2), substr($d, 2, 4), substr($d, 6));
        return $this->telefone;
    }

    public function getEmail(): ?string { return $this->email; }
    public function setEmail(?string $v): self { $this->email = $v; return $this; }

    public function isReceberEmail(): bool { return $this->receberEmail; }
    public function setReceberEmail(bool $v): self { $this->receberEmail = $v; return $this; }

    public function getPasswordHash(): ?string { return $this->passwordHash; }
    public function setPasswordHash(?string $v): self { $this->passwordHash = $v; return $this; }

    public function isAtivo(): bool { return $this->ativo; }
    public function setAtivo(bool $v): self { $this->ativo = $v; return $this; }

    /** @return Collection<int, CustomerAddress> */
    public function getEnderecos(): Collection { return $this->enderecos; }

    public function addEndereco(CustomerAddress $v): self
    {
        if (!$this->enderecos->contains($v)) {
            $this->enderecos->add($v);
            $v->setCliente($this);
        }
        return $this;
    }

    /** Endereço usado para entrega (o cadastro mantém um endereço de entrega obrigatório). */
    public function getEnderecoEntrega(): ?CustomerAddress
    {
        foreach ($this->enderecos as $endereco) {
            if ($endereco->getTipo() === 'ENTREGA') return $endereco;
        }
        return null;
    }
}
