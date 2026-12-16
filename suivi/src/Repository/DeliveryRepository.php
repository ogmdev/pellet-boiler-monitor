<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Delivery;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Delivery>
 */
class DeliveryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Delivery::class);
    }

    /**
     * @return list<Delivery>
     */
    public function chronological(): array
    {
        return $this->createQueryBuilder('d')
            ->orderBy('d.date', \SortDirection::Ascending)
            ->addOrderBy('d.id', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }
}
