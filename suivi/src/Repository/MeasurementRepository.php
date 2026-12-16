<?php

declare(strict_types=1);

namespace App\Repository;

use App\Analysis\Minute;
use App\Entity\Measurement;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Measurement>
 *
 * @phpstan-type Row array<string, \DateTimeImmutable|float|int|bool|null>
 */
class MeasurementRepository extends ServiceEntityRepository
{
    private const array BOOLEAN_COLUMNS = ['burner_demand', 'pump1', 'pump2', 'dhw_pump', 'charge_pump', 'suction', 'igniter'];

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Measurement::class);
    }

    /**
     * @param list<Row> $rows
     */
    public function replace(array $rows, \DateTimeImmutable $start, \DateTimeImmutable $end): void
    {
        $connection = $this->getEntityManager()->getConnection();
        $types = ['recorded_at' => Types::DATETIME_IMMUTABLE];
        foreach (self::BOOLEAN_COLUMNS as $column) {
            $types[$column] = Types::BOOLEAN;
        }

        $connection->transactional(static function () use ($connection, $rows, $types, $start, $end): void {
            $connection->executeStatement(
                'DELETE FROM measurement WHERE recorded_at >= ? AND recorded_at < ?',
                [$start, $end],
                [Types::DATETIME_IMMUTABLE, Types::DATETIME_IMMUTABLE],
            );
            foreach ($rows as $row) {
                $connection->insert('measurement', $row, $types);
            }
        });
    }

    /**
     * @return list<Minute>
     */
    public function between(\DateTimeImmutable $start, \DateTimeImmutable $end): array
    {
        $utc = new \DateTimeZone('UTC');

        return array_map(
            static fn (array $row): Minute => Minute::fromRow($row, $utc),
            $this->getEntityManager()->getConnection()->fetchAllAssociative(
                'SELECT * FROM measurement WHERE recorded_at >= ? AND recorded_at < ? ORDER BY recorded_at',
                [$start->setTimezone($utc), $end->setTimezone($utc)],
                [Types::DATETIME_IMMUTABLE, Types::DATETIME_IMMUTABLE],
            ),
        );
    }

    public function lastRecordedAt(): ?\DateTimeImmutable
    {
        $value = $this->getEntityManager()->getConnection()->fetchOne('SELECT MAX(recorded_at) FROM measurement');

        return \is_string($value) ? new \DateTimeImmutable($value, new \DateTimeZone('UTC')) : null;
    }

    public function lastRecordedBefore(\DateTimeImmutable $instant): ?\DateTimeImmutable
    {
        return $this->recordedAt('SELECT MAX(recorded_at) FROM measurement WHERE recorded_at < ?', $instant);
    }

    public function firstRecordedFrom(\DateTimeImmutable $instant): ?\DateTimeImmutable
    {
        return $this->recordedAt('SELECT MIN(recorded_at) FROM measurement WHERE recorded_at >= ?', $instant);
    }

    private function recordedAt(string $query, \DateTimeImmutable $instant): ?\DateTimeImmutable
    {
        $utc = new \DateTimeZone('UTC');
        $value = $this->getEntityManager()->getConnection()->fetchOne($query, [$instant->setTimezone($utc)], [Types::DATETIME_IMMUTABLE]);

        return \is_string($value) ? new \DateTimeImmutable($value, $utc) : null;
    }
}
