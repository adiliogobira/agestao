<?php
namespace App\Module\Sales\Entity;

use App\Module\Customer\Entity\Customer;
use Doctrine\ORM\Mapping as ORM;
use App\Module\Shared\Entity\TenantAwareEntity;

#[ORM\Entity]
#[ORM\Table(name: 'venda')]
class Sale
{
    use TenantAwareEntity;
    #[ORM\Id, ORM\GeneratedValue, ORM\Column] private ?int $id = null;
    #[ORM\Column(length: 30, unique: true)] private string $numero;
    #[ORM\Column] private \DateTimeImmutable $criadaEm;
    #[ORM\Column(length: 20)] private string $status = 'CONCLUIDA';
    #[ORM\Column(type: 'decimal', precision: 12, scale: 2)] private string $subtotal = '0.00';
    #[ORM\Column(type: 'decimal', precision: 12, scale: 2)] private string $desconto = '0.00';
    #[ORM\Column(type: 'decimal', precision: 12, scale: 2)] private string $total = '0.00';
    #[ORM\Column] private int $usuarioId;

    /** Cliente vinculado (nulo = consumidor final). */
    #[ORM\ManyToOne(targetEntity: Customer::class)]
    #[ORM\JoinColumn(name: 'cliente_id', nullable: true, onDelete: 'SET NULL')]
    private ?Customer $cliente = null;

    /** Dados do cliente copiados no momento da venda, para o histórico não mudar com edições futuras. */
    #[ORM\Column(name: 'cliente_nome', length: 160, nullable: true)] private ?string $clienteNome = null;
    #[ORM\Column(name: 'cliente_cpf', length: 14, nullable: true)] private ?string $clienteCpf = null;
    #[ORM\Column(name: 'cliente_email', length: 180, nullable: true)] private ?string $clienteEmail = null;
    #[ORM\Column(name: 'enviar_nota_email')] private bool $enviarNotaEmail = false;
    #[ORM\Column(name: 'tipo_atendimento', length: 20)] private string $tipoAtendimento = 'BALCAO';
    /** VENDA ou CONSUMO_INTERNO. Consumo interno não é faturamento, não gera nota nem comissão. */
    #[ORM\Column(name: 'tipo_operacao', length: 20, options: ['default' => 'VENDA'])] private string $tipoOperacao = 'VENDA';

    public function getTipoOperacao(): string { return $this->tipoOperacao; }
    public function setTipoOperacao(string $v): self { $this->tipoOperacao = $v; return $this; }

    public function getId(): ?int { return $this->id; }
    public function getNumero(): string { return $this->numero; }
    public function setNumero(string $v): self { $this->numero = $v; return $this; }
    public function getCriadaEm(): \DateTimeImmutable { return $this->criadaEm; }
    public function setCriadaEm(\DateTimeImmutable $v): self { $this->criadaEm = $v; return $this; }
    public function getStatus(): string { return $this->status; }
    public function setStatus(string $v): self { $this->status = $v; return $this; }
    public function getSubtotal(): string { return $this->subtotal; }
    public function setSubtotal(string $v): self { $this->subtotal = $v; return $this; }
    public function getDesconto(): string { return $this->desconto; }
    public function setDesconto(string $v): self { $this->desconto = $v; return $this; }
    public function getTotal(): string { return $this->total; }
    public function setTotal(string $v): self { $this->total = $v; return $this; }
    public function getUsuarioId(): int { return $this->usuarioId; }
    public function setUsuarioId(int $v): self { $this->usuarioId = $v; return $this; }

    public function getCliente(): ?Customer { return $this->cliente; }
    public function setCliente(?Customer $v): self { $this->cliente = $v; return $this; }
    public function getClienteId(): ?int { return $this->cliente?->getId(); }

    public const CLIENTE_PADRAO = 'Consumidor Final';

    public function getClienteNome(): ?string { return $this->clienteNome; }
    /** Nome exibido em telas e relatórios: o cliente vinculado ou "Consumidor Final". */
    public function getNomeCliente(): string { return $this->clienteNome ?? self::CLIENTE_PADRAO; }
    public function setClienteNome(?string $v): self { $this->clienteNome = $v; return $this; }
    public function getClienteCpf(): ?string { return $this->clienteCpf; }
    public function setClienteCpf(?string $v): self { $this->clienteCpf = $v; return $this; }
    public function getClienteEmail(): ?string { return $this->clienteEmail; }
    public function setClienteEmail(?string $v): self { $this->clienteEmail = $v; return $this; }
    public function isEnviarNotaEmail(): bool { return $this->enviarNotaEmail; }
    public function setEnviarNotaEmail(bool $v): self { $this->enviarNotaEmail = $v; return $this; }
    public function getTipoAtendimento(): string { return $this->tipoAtendimento; }
    public function setTipoAtendimento(string $v): self { $this->tipoAtendimento = $v; return $this; }
}
