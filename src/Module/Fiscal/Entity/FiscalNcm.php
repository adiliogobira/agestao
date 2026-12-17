<?php
namespace App\Module\Fiscal\Entity;

use Doctrine\ORM\Mapping as ORM;
use App\Module\Shared\Entity\TenantAwareEntity;

/**
 * Tabela de NCM por estabelecimento, com as alíquotas padrão de cada código.
 * O produto copia esses valores ao ser cadastrado e pode ajustá-los individualmente.
 */
#[ORM\Entity]
#[ORM\Table(name: 'fiscal_ncm', uniqueConstraints: [
    ['name' => 'UNIQ_NCM_TENANT_CODIGO', 'columns' => ['estabelecimento_id', 'codigo']],
])]
class FiscalNcm
{
    use TenantAwareEntity;

    #[ORM\Id, ORM\GeneratedValue, ORM\Column] private ?int $id = null;
    #[ORM\Column(length: 8)] private string $codigo = '';
    #[ORM\Column(length: 255)] private string $descricao = '';
    #[ORM\Column(length: 7, nullable: true)] private ?string $cest = null;
    #[ORM\Column(name: 'cfop_padrao', length: 4, nullable: true)] private ?string $cfopPadrao = null;
    #[ORM\Column(name: 'situacao_icms', length: 3)] private string $situacaoIcms = '00';
    #[ORM\Column(name: 'aliquota_icms', type: 'decimal', precision: 7, scale: 4, options: ['default' => 0])] private string $aliquotaIcms = '0.0000';
    #[ORM\Column(name: 'cst_ipi', length: 2, nullable: true)] private ?string $cstIpi = null;
    #[ORM\Column(name: 'aliquota_ipi', type: 'decimal', precision: 7, scale: 4, options: ['default' => 0])] private string $aliquotaIpi = '0.0000';
    #[ORM\Column(name: 'cst_pis', length: 2, nullable: true)] private ?string $cstPis = null;
    #[ORM\Column(name: 'aliquota_pis', type: 'decimal', precision: 7, scale: 4, options: ['default' => 0])] private string $aliquotaPis = '0.0000';
    #[ORM\Column(name: 'cst_cofins', length: 2, nullable: true)] private ?string $cstCofins = null;
    #[ORM\Column(name: 'aliquota_cofins', type: 'decimal', precision: 7, scale: 4, options: ['default' => 0])] private string $aliquotaCofins = '0.0000';
    #[ORM\Column] private bool $ativo = true;

    public function getId(): ?int { return $this->id; }
    public function getCodigo(): string { return $this->codigo; }
    public function setCodigo(string $v): self { $this->codigo = $v; return $this; }
    public function getDescricao(): string { return $this->descricao; }
    public function setDescricao(string $v): self { $this->descricao = $v; return $this; }
    public function getCest(): ?string { return $this->cest; }
    public function setCest(?string $v): self { $this->cest = $v; return $this; }
    public function getCfopPadrao(): ?string { return $this->cfopPadrao; }
    public function setCfopPadrao(?string $v): self { $this->cfopPadrao = $v; return $this; }
    public function getSituacaoIcms(): string { return $this->situacaoIcms; }
    public function setSituacaoIcms(string $v): self { $this->situacaoIcms = $v; return $this; }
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
    public function isAtivo(): bool { return $this->ativo; }
    public function setAtivo(bool $v): self { $this->ativo = $v; return $this; }
}
