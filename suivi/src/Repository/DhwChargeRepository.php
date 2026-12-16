<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\DhwCharge;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<DhwCharge>
 */
class DhwChargeRepository extends ServiceEntityRepository
{
    private const string STARTS_BETWEEN = 'c.startedAt >= :start AND c.startedAt < :end';

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DhwCharge::class);
    }

    /**
     * @return list<DhwCharge>
     */
    public function startedBetween(\DateTimeImmutable $start, \DateTimeImmutable $end): array
    {
        return $this->createQueryBuilder('c')
            ->where(self::STARTS_BETWEEN)
            ->setParameter('start', $start->setTimezone(new \DateTimeZone('UTC')))
            ->setParameter('end', $end->setTimezone(new \DateTimeZone('UTC')))
            ->orderBy('c.startedAt')
            ->getQuery()
            ->getResult();
    }

    public function deleteStartedBetween(\DateTimeImmutable $start, \DateTimeImmutable $end): void
    {
        $this->createQueryBuilder('c')
            ->delete()
            ->where(self::STARTS_BETWEEN)
            ->setParameter('start', $start->setTimezone(new \DateTimeZone('UTC')))
            ->setParameter('end', $end->setTimezone(new \DateTimeZone('UTC')))
            ->getQuery()
            ->execute();
    }
}
