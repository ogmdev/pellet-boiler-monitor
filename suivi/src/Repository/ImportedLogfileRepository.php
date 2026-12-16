<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ImportedLogfile;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ImportedLogfile>
 */
class ImportedLogfileRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ImportedLogfile::class);
    }
}
