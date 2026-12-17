<?php
namespace App\Module\Product\Entity;

use Doctrine\ORM\Mapping as ORM;
use App\Module\Shared\Entity\TenantAwareEntity;

#[ORM\Entity(repositoryClass: \App\Module\Product\Repository\ProductRepository::class)]
#[ORM\Table(name: 'produto')]
class Product
{
    use TenantAwareEntity;

    #[ORM\Id, ORM\GeneratedValue, ORM\Column] private ?int $id = null;
    #[ORM\Column(length: 160)] private string $nome = '';
    #[ORM\Column(length: 60, nullable: true)] private ?string $sku = null;
    #[ORM\Column(length: 14, nullable: true)] private ?string $ean = null;
    #[ORM\Column(name: 'registro_anvisa', length: 30, nullable: true)] private ?string $registroAnvisa = null;
    #[ORM\Column(length: 6, options: ['default' => 'UN'])] private string $unidade = 'UN';
    #[ORM\Column(type: 'decimal', precision: 12, scale: 2)] private string $preco = '0.00';
    #[ORM\Column(type: 'decimal', precision: 12, scale: 2)] private string $custo = '0.00';
    /** Acréscimo de precificação (%), usado pelo PriceCalculator. Não é o ICMS da nota. */
    #[ORM\Column(type: 'decimal', precision: 7, scale: 4)] private string $aliquota = '0.0000';
    #[ORM\Column(type: 'decimal', precision: 12, scale: 3)] private string $estoque = '0.000';
    #[ORM\Column(length: 30, nullable: true)] private ?string $cfop = null;
    #[ORM\Column] private bool $ativo = true;
    #[ORM\Column(nullable: true)] private ?int $categoriaId = null;

    // Classificação fiscal (NF-e)
    #[ORM\Column(length: 8, nullable: true)] private ?string $ncm = null;
    #[ORM\Column(length: 7, nullable: true)] private ?string $cest = null;
    #[ORM\Column(type: 'smallint', options: ['default' => 0])] private int $origem = 0;
    #[ORM\Column(name: 'cst_icms', length: 2, nullable: true)] private ?string $cstIcms = null;
    #[ORM\Column(length: 3, nullable: true)] private ?string $csosn = null;
    #[ORM\Column(name: 'aliquota_icms', type: 'decimal', precision: 7, scale: 4, options: ['default' => 0])] private string $aliquotaIcms = '0.0000';
    #[ORM\Column(name: 'cst_ipi', length: 2, nullable: true)] private ?string $cstIpi = null;
    #[ORM\Column(name: 'aliquota_ipi', type: 'decimal', precision: 7, scale: 4, options: ['default' => 0])] private string $aliquotaIpi = '0.0000';
    #[ORM\Column(name: 'cst_pis', length: 2, nullable: true)] private ?string $cstPis = null;
    #[ORM\Column(name: 'aliquota_pis', type: 'decimal', precision: 7, scale: 4, options: ['default' => 0])] private string $aliquotaPis = '0.0000';
    #[ORM\Column(name: 'cst_cofins', length: 2, nullable: true)] private ?string $cstCofins = null;
    #[ORM\Column(name: 'aliquota_cofins', type: 'decimal', precision: 7, scale: 4, options: ['default' => 0])] private string $aliquotaCofins = '0.0000';

    public function getId(): ?int { return $this->id; }
    public function getNome(): string { return $this->nome; }
    public function setNome(string $v): self { $this->nome = $v; return $this; }
    public function getSku(): ?string { return $this->sku; }
    public function setSku(?string $v): self { $this->sku = $v; return $this; }
    public function getEan(): ?string { return $this->ean; }
    public function setEan(?string $v): self { $this->ean = $v; return $this; }
    public function getRegistroAnvisa(): ?string { return $this->registroAnvisa; }
    public function setRegistroAnvisa(?string $v): self { $this->registroAnvisa = $v; return $this; }
    public function getUnidade(): string { return $this->unidade; }
    public function setUnidade(string $v): self { $this->unidade = $v; return $this; }
    public function getPreco(): string { return $this->preco; }
    public function setPreco(string $v): self { $this->preco = $v; return $this; }
    public function getCusto(): string { return $this->custo; }
    public function setCusto(string $v): self { $this->custo = $v; return $this; }
    public function getAliquota(): string { return $this->aliquota; }
    public function setAliquota(string $v): self { $this->aliquota = $v; return $this; }
    public function getEstoque(): string { return $this->estoque; }
    public function setEstoque(string $v): self { $this->estoque = $v; return $this; }
    public function getCfop(): ?string { return $this->cfop; }
    public function setCfop(?string $v): self { $this->cfop = $v; return $this; }
    public function isAtivo(): bool { return $this->ativo; }
    public function setAtivo(bool $v): self { $this->ativo = $v; return $this; }
    public function getCategoriaId(): ?int { return $this->categoriaId; }
    public function setCategoriaId(?int $v): self { $this->categoriaId = $v; return $this; }

    public function getNcm(): ?string { return $this->ncm; }
    public function setNcm(?string $v): self { $this->ncm = $v; return $this; }
    public function getCest(): ?string { return $this->cest; }
    public function setCest(?string $v): self { $this->cest = $v; return $this; }
    public function getOrigem(): int { return $this->origem; }
    public function setOrigem(int $v): self { $this->origem = $v; return $this; }
    public function getCstIcms(): ?string { return $this->cstIcms; }
    public function setCstIcms(?string $v): self { $this->cstIcms = $v; return $this; }
    public function getCsosn(): ?string { return $this->csosn; }
    public function setCsosn(?string $v): self { $this->csosn = $v; return $this; }

    /** Situação tributária do ICMS: CST (2 dígitos) ou CSOSN (3 dígitos), conforme o regime. */
    public function getSituacaoIcms(): ?string { return $this->cstIcms ?? $this->csosn; }

    public function getAliquotaIcms(): string { return $this->aliquotaIcms; }
    public function setAliquotaIcms(string $v): self { $this->aliquotaIcms = $v; return $this; }
    public function getCstIpi(): ?string { return $this->cstIpi; }
    public function setCstIpi(?string $v): self { $this->cstIpi = $v; return $this; }
    public function getAliquotaIpi(): string { return $this->aliquotaIpi; }
    public function setAliquotaIpi(string $v): self { $this->aliquotaIpi = $v; return $this; }
    public function getCstPis(): ?string { return $this->cstPis; }
    public function setCstPis(?string $v): self { $this->cstPis = $v; return $this; }
    public function getAliquotaPis(): string { return $this->aliquotaPis; }
    public function setAliquotaPis(string $v): self { $this->aliquotaPis = $v; return $this; }
    public function getCstCofins(): ?string { return $this->cstCofins; }
    public function setCstCofins(?string $v): self { $this->cstCofins = $v; return $this; }
    public function getAliquotaCofins(): string { return $this->aliquotaCofins; }
    public function setAliquotaCofins(string $v): self { $this->aliquotaCofins = $v; return $this; }
}
