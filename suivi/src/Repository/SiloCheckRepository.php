<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\SiloCheck;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<SiloCheck>
 */
class SiloCheckRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SiloCheck::class);
    }

    /**
     * @return list<SiloCheck>
     */
    public function chronological(): array
    {
        return $this->createQueryBuilder('s')
            ->orderBy('s.date', \SortDirection::Ascending)
            ->addOrderBy('s.id', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }
}
