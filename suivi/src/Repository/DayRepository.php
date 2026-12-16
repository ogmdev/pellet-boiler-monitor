<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Day;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Day>
 */
class DayRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Day::class);
    }

    /**
     * @return list<Day>
     */
    public function latest(int $count): array
    {
        return array_reverse($this->createQueryBuilder('d')->orderBy('d.date', \SortDirection::Descending)->setMaxResults($count)->getQuery()->getResult());
    }

    /**
     * @return list<Day>
     */
    public function between(\DateTimeImmutable $start, \DateTimeImmutable $end): array
    {
        return $this->createQueryBuilder('d')
            ->where('d.date >= :start AND d.date < :end')
            ->setParameter('start', $start->format('Y-m-d'))
            ->setParameter('end', $end->format('Y-m-d'))
            ->orderBy('d.date')
            ->getQuery()
            ->getResult();
    }

    public function previous(\DateTimeImmutable $date): ?Day
    {
        return $this->createQueryBuilder('d')
            ->where('d.date < :date')
            ->setParameter('date', $date->format('Y-m-d'))
            ->orderBy('d.date', \SortDirection::Descending)
            ->setMaxResults(1)
            ->getQuery()
            ->getResult()[0] ?? null;
    }

    public function next(\DateTimeImmutable $date): ?Day
    {
        return $this->createQueryBuilder('d')
            ->where('d.date > :date')
            ->setParameter('date', $date->format('Y-m-d'))
            ->orderBy('d.date')
            ->setMaxResults(1)
            ->getQuery()
            ->getResult()[0] ?? null;
    }
}
