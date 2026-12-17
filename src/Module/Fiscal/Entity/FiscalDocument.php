<?php
namespace App\Module\Fiscal\Entity;

use Doctrine\ORM\Mapping as ORM;
use App\Module\Shared\Entity\TenantAwareEntity;

#[ORM\Entity]
#[ORM\Table(name: 'documento_fiscal')]
class FiscalDocument
{
    use TenantAwareEntity;

    public const STATUS_RASCUNHO = 'RASCUNHO';

    #[ORM\Id, ORM\GeneratedValue, ORM\Column] private ?int $id = null;
    #[ORM\Column(name: 'venda_id', nullable: true)] private ?int $vendaId = null;
    #[ORM\Column(length: 10)] private string $modelo = '55';
    #[ORM\Column(length: 30)] private string $status = self::STATUS_RASCUNHO;
    #[ORM\Column(name: 'xml_path', length: 255, nullable: true)] private ?string $xmlPath = null;
    #[ORM\Column(length: 100, nullable: true)] private ?string $chave = null;
    #[ORM\Column(name: 'criado_em')] private \DateTimeImmutable $criadoEm;
    #[ORM\Column(nullable: true)] private ?int $numero = null;
    #[ORM\Column(options: ['default' => 1])] private int $serie = 1;
    /** 1 = produção, 2 = homologação. */
    #[ORM\Column(type: 'smallint', options: ['default' => 2])] private int $ambiente = 2;
    #[ORM\Column(length: 30, nullable: true)] private ?string $protocolo = null;
    #[ORM\Column(length: 500, nullable: true)] private ?string $mensagem = null;
    #[ORM\Column(name: 'emitido_em', nullable: true)] private ?\DateTimeImmutable $emitidoEm = null;

    public function __construct() { $this->criadoEm = new \DateTimeImmutable(); }

    public function getId(): ?int { return $this->id; }
    public function getVendaId(): ?int { return $this->vendaId; }
    public function setVendaId(?int $v): self { $this->vendaId = $v; return $this; }
    public function getModelo(): string { return $this->modelo; }
    public function setModelo(string $v): self { $this->modelo = $v; return $this; }
    public function getStatus(): string { return $this->status; }
    public function setStatus(string $v): self { $this->status = $v; return $this; }
    public function getXmlPath(): ?string { return $this->xmlPath; }
    public function setXmlPath(?string $v): self { $this->xmlPath = $v; return $this; }
    public function getChave(): ?string { return $this->chave; }
    public function setChave(?string $v): self { $this->chave = $v; return $this; }
    public function getCriadoEm(): \DateTimeImmutable { return $this->criadoEm; }
    public function setCriadoEm(\DateTimeImmutable $v): self { $this->criadoEm = $v; return $this; }
    public function getNumero(): ?int { return $this->numero; }
    public function setNumero(?int $v): self { $this->numero = $v; return $this; }
    public function getSerie(): int { return $this->serie; }
    public function setSerie(int $v): self { $this->serie = $v; return $this; }
    public function getAmbiente(): int { return $this->ambiente; }
    public function setAmbiente(int $v): self { $this->ambiente = $v; return $this; }
    public function getProtocolo(): ?string { return $this->protocolo; }
    public function setProtocolo(?string $v): self { $this->protocolo = $v; return $this; }
    public function getMensagem(): ?string { return $this->mensagem; }
    public function setMensagem(?string $v): self { $this->mensagem = $v !== null ? mb_substr($v, 0, 500) : null; return $this; }
    public function getEmitidoEm(): ?\DateTimeImmutable { return $this->emitidoEm; }
    public function setEmitidoEm(?\DateTimeImmutable $v): self { $this->emitidoEm = $v; return $this; }
}
