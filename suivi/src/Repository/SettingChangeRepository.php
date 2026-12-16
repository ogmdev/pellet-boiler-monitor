<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\SettingChange;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<SettingChange>
 */
class SettingChangeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SettingChange::class);
    }

    /**
     * @return list<SettingChange>
     */
    public function mostRecent(?int $count = null): array
    {
        return $this->createQueryBuilder('s')
            ->orderBy('s.effectiveAt', \SortDirection::Descending)
            ->addOrderBy('s.id', \SortDirection::Descending)
            ->setMaxResults($count)
            ->getQuery()
            ->getResult();
    }

    public function latestWhoseVariableStartsWith(string $prefix): ?SettingChange
    {
        return $this->createQueryBuilder('s')
            ->where('SUBSTRING(s.variable, 1, :length) = :prefix')
            ->setParameter('length', mb_strlen($prefix))
            ->setParameter('prefix', $prefix)
            ->orderBy('s.effectiveAt', \SortDirection::Descending)
            ->setMaxResults(1)
            ->getQuery()
            ->getResult()[0] ?? null;
    }

    /**
     * @return list<SettingChange>
     */
    public function between(\DateTimeImmutable $start, \DateTimeImmutable $end): array
    {
        return $this->createQueryBuilder('s')
            ->where('s.effectiveAt >= :start AND s.effectiveAt < :end')
            ->setParameter('start', $start->setTimezone(new \DateTimeZone('UTC')))
            ->setParameter('end', $end->setTimezone(new \DateTimeZone('UTC')))
            ->orderBy('s.effectiveAt')
            ->addOrderBy('s.id')
            ->getQuery()
            ->getResult();
    }
}
