<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Reading;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Reading>
 */
class ReadingRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Reading::class);
    }

    public function latest(): ?Reading
    {
        return $this->findOneBy([], ['recordedAt' => 'DESC', 'id' => 'DESC']);
    }

    /**
     * @return list<Reading>
     */
    public function around(\DateTimeImmutable $start, \DateTimeImmutable $end): array
    {
        $utc = new \DateTimeZone('UTC');
        $previous = $this->createQueryBuilder('r')
            ->where('r.recordedAt < :start')
            ->setParameter('start', $start->setTimezone($utc))
            ->orderBy('r.recordedAt', \SortDirection::Descending)
            ->setMaxResults(1)
            ->getQuery()
            ->getResult();

        return [...$previous, ...$this->createQueryBuilder('r')
            ->where('r.recordedAt >= :start AND r.recordedAt < :end')
            ->setParameter('start', $start->setTimezone($utc))
            ->setParameter('end', $end->setTimezone($utc))
            ->orderBy('r.recordedAt')
            ->getQuery()
            ->getResult()];
    }
}
