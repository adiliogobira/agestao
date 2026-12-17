<?php
namespace App\Module\Establishment\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'estabelecimento_configuracao')]
class EstablishmentSetting
{
    #[ORM\Id, ORM\Column(name: 'estabelecimento_id')] private int $estabelecimentoId;
    #[ORM\Column(type: 'decimal', precision: 7, scale: 4, nullable: true)] private ?string $aliquotaGlobal = null;
    #[ORM\Column(length: 18, nullable: true)] private ?string $cnpj = null;
    #[ORM\Column(length: 160, nullable: true)] private ?string $razaoSocial = null;
    #[ORM\Column(length: 180, nullable: true)] private ?string $emailContabilidade = null;
    #[ORM\Column(name: 'inscricao_estadual', length: 14, nullable: true)] private ?string $inscricaoEstadual = null;
    #[ORM\Column(name: 'regime_tributario', type: 'smallint', nullable: true)] private ?int $regimeTributario = null;
    #[ORM\Column(length: 160, nullable: true)] private ?string $logradouro = null;
    #[ORM\Column(name: 'numero_endereco', length: 20, nullable: true)] private ?string $numeroEndereco = null;
    #[ORM\Column(name: 'complemento_endereco', length: 100, nullable: true)] private ?string $complementoEndereco = null;
    #[ORM\Column(length: 100, nullable: true)] private ?string $bairro = null;
    #[ORM\Column(length: 100, nullable: true)] private ?string $cidade = null;
    #[ORM\Column(length: 2, nullable: true)] private ?string $uf = null;
    #[ORM\Column(length: 8, nullable: true)] private ?string $cep = null;
    #[ORM\Column(name: 'codigo_municipio', length: 7, nullable: true)] private ?string $codigoMunicipio = null;
    #[ORM\Column(name: 'csc_id', length: 10, nullable: true)] private ?string $cscId = null;
    #[ORM\Column(name: 'csc_cifrado', type: 'blob', nullable: true)] private ?string $cscCifrado = null;
    public function getEstabelecimentoId(): int { return $this->estabelecimentoId; }
    public function setEstabelecimentoId(int $v): self { $this->estabelecimentoId = $v; return $this; }
    public function getAliquotaGlobal(): ?string { return $this->aliquotaGlobal; }
    public function setAliquotaGlobal(?string $v): self { $this->aliquotaGlobal = $v; return $this; }
    public function getCnpj(): ?string { return $this->cnpj; }
    public function setCnpj(?string $v): self { $this->cnpj = $v; return $this; }
    public function getRazaoSocial(): ?string { return $this->razaoSocial; }
    public function setRazaoSocial(?string $v): self { $this->razaoSocial = $v; return $this; }
    public function getEmailContabilidade(): ?string { return $this->emailContabilidade; }
    public function setEmailContabilidade(?string $v): self { $this->emailContabilidade = $v; return $this; }

    public function getInscricaoEstadual(): ?string { return $this->inscricaoEstadual; }
    public function setInscricaoEstadual(?string $v): self { $this->inscricaoEstadual = $v; return $this; }
    public function getRegimeTributario(): ?int { return $this->regimeTributario; }
    public function setRegimeTributario(?int $v): self { $this->regimeTributario = $v; return $this; }
    public function getLogradouro(): ?string { return $this->logradouro; }
    public function setLogradouro(?string $v): self { $this->logradouro = $v; return $this; }
    public function getNumeroEndereco(): ?string { return $this->numeroEndereco; }
    public function setNumeroEndereco(?string $v): self { $this->numeroEndereco = $v; return $this; }
    public function getComplementoEndereco(): ?string { return $this->complementoEndereco; }
    public function setComplementoEndereco(?string $v): self { $this->complementoEndereco = $v; return $this; }
    public function getBairro(): ?string { return $this->bairro; }
    public function setBairro(?string $v): self { $this->bairro = $v; return $this; }
    public function getCidade(): ?string { return $this->cidade; }
    public function setCidade(?string $v): self { $this->cidade = $v; return $this; }
    public function getUf(): ?string { return $this->uf; }
    public function setUf(?string $v): self { $this->uf = $v; return $this; }
    public function getCep(): ?string { return $this->cep; }
    public function setCep(?string $v): self { $this->cep = $v; return $this; }
    public function getCodigoMunicipio(): ?string { return $this->codigoMunicipio; }
    public function setCodigoMunicipio(?string $v): self { $this->codigoMunicipio = $v; return $this; }
    #[ORM\Column(name: 'emitir_nfe_pdv', options: ['default' => false])] private bool $emitirNfePdv = false;
    #[ORM\Column(name: 'modelo_nota_pdv', type: 'smallint', options: ['default' => 65])] private int $modeloNotaPdv = 65;

    #[ORM\Column(name: 'consumo_interno_habilitado', options: ['default' => false])] private bool $consumoInternoHabilitado = false;
    #[ORM\Column(name: 'consumo_politica', type: 'smallint', options: ['default' => 1])] private int $consumoPolitica = 1;
    #[ORM\Column(name: 'consumo_desconto_percentual', type: 'decimal', precision: 5, scale: 2, options: ['default' => 0])] private string $consumoDescontoPercentual = '0.00';

    public function isConsumoInternoHabilitado(): bool { return $this->consumoInternoHabilitado; }
    public function setConsumoInternoHabilitado(bool $v): self { $this->consumoInternoHabilitado = $v; return $this; }
    public function getConsumoPolitica(): int { return $this->consumoPolitica; }
    public function setConsumoPolitica(int $v): self { $this->consumoPolitica = $v; return $this; }
    public function getConsumoDescontoPercentual(): string { return $this->consumoDescontoPercentual; }
    public function setConsumoDescontoPercentual(string $v): self { $this->consumoDescontoPercentual = $v; return $this; }

    public function isEmitirNfePdv(): bool { return $this->emitirNfePdv; }
    public function setEmitirNfePdv(bool $v): self { $this->emitirNfePdv = $v; return $this; }
    public function getModeloNotaPdv(): int { return $this->modeloNotaPdv; }
    public function setModeloNotaPdv(int $v): self { $this->modeloNotaPdv = $v; return $this; }

    public function getCscId(): ?string { return $this->cscId; }
    public function setCscId(?string $v): self { $this->cscId = $v; return $this; }
    public function getCscCifrado(): ?string { return $this->cscCifrado; }
    public function setCscCifrado(?string $v): self { $this->cscCifrado = $v; return $this; }
}
