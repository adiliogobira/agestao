<?php
namespace App\Module\Customer\Repository;
use App\Module\Customer\Entity\Customer;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
class CustomerRepository extends ServiceEntityRepository {
    public function __construct(ManagerRegistry $registry) { parent::__construct($registry, Customer::class); }

    /**
     * Busca clientes ativos do estabelecimento por nome, e-mail ou CPF (prefixo de dígitos).
     *
     * @return Customer[]
     */
    public function searchForTenant(int $tenant, string $term): array
    {
        $qb = $this->createQueryBuilder('c')
            ->andWhere('c.estabelecimentoId = :tenant')->setParameter('tenant', $tenant)
            ->andWhere('c.ativo = :ativo')->setParameter('ativo', true)
            ->orderBy('c.nome', 'ASC')
            ->setMaxResults(15);

        $conditions = $qb->expr()->orX(
            $qb->expr()->like('c.nome', ':like'),
            $qb->expr()->like('c.email', ':like')
        );
        $digits = preg_replace('/\D+/', '', $term) ?? '';
        if ($digits !== '') {
            $conditions->add($qb->expr()->like('c.cpf', ':digits'));
            $qb->setParameter('digits', $digits.'%');
        }
        $qb->andWhere($conditions)->setParameter('like', '%'.$term.'%');

        return $qb->getQuery()->getResult();
    }
}
