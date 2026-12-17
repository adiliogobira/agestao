<?php
namespace App\Module\Shared\Entity;

use Doctrine\ORM\Mapping as ORM;

trait TenantAwareEntity
{
    #[ORM\Column(name: 'estabelecimento_id', type: 'integer')]
    protected int $estabelecimentoId;

    public function getEstabelecimentoId(): int { return $this->estabelecimentoId; }
    public function setEstabelecimentoId(int $id): static { $this->estabelecimentoId = $id; return $this; }
}
