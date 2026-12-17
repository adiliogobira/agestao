<?php
namespace App\Module\Product\Repository;

use App\Module\Product\Entity\Product;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class ProductRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry) { parent::__construct($registry, Product::class); }

    public function searchForTenant(int $tenantId, string $term, int $limit = 12): array
    {
        return $this->createQueryBuilder('p')
            ->andWhere('p.estabelecimentoId = :tenant')->setParameter('tenant', $tenantId)
            ->andWhere('p.ativo = true')
            ->andWhere('p.nome LIKE :term OR p.ean LIKE :term OR p.sku LIKE :term')
            ->setParameter('term', '%'.$term.'%')
            ->setMaxResults(min($limit, 30))->getQuery()->getResult();
    }
}
