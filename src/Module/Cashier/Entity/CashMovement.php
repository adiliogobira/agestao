<?php
namespace App\Module\Cashier\Entity;

use Doctrine\ORM\Mapping as ORM;
use App\Module\Shared\Entity\TenantAwareEntity;

#[ORM\Entity]
#[ORM\Table(name: 'caixa_movimentacao')]
class CashMovement
{
    use TenantAwareEntity;
    #[ORM\Id, ORM\GeneratedValue, ORM\Column] private ?int $id = null;
    #[ORM\Column] private \DateTimeImmutable $ocorridaEm;
    #[ORM\Column(length: 20)] private string $tipo;
    #[ORM\Column(length: 30)] private string $origem;
    #[ORM\Column(type: 'decimal', precision: 12, scale: 2)] private string $valor;
    #[ORM\Column(length: 255)] private string $descricao;
    #[ORM\Column(nullable: true)] private ?int $vendaId = null;
}
