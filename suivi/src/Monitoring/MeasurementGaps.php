<?php

declare(strict_types=1);

namespace App\Monitoring;

use App\Entity\Day;

final readonly class MeasurementGaps
{
    public const int DAYS = 7;

    /**
     * @param list<Day>                $daysWithGaps
     * @param list<\DateTimeImmutable> $daysWithoutMeasurement
     */
    private function __construct(
        public array $daysWithGaps,
        public array $daysWithoutMeasurement,
    ) {
    }

    /**
     * @param list<Day> $chronologicalDays
     */
    public static function atTheEndOf(array $chronologicalDays): self
    {
        if ([] === $chronologicalDays) {
            return new self([], []);
        }
        $byDate = Day::indexedByDate($chronologicalDays);
        $first = $chronologicalDays[0]->getDate();
        $last = array_last($chronologicalDays)->getDate();
        $daysWithGaps = [];
        $daysWithoutMeasurement = [];
        for ($offset = 0; $offset < self::DAYS; ++$offset) {
            $date = $last->modify(\sprintf('-%d days', $offset));
            $day = $byDate[$date->format('Y-m-d')] ?? null;
            if (null !== $day && [] !== $day->getGaps()) {
                $daysWithGaps[] = $day;
            } elseif (null === $day && $date > $first) {
                $daysWithoutMeasurement[] = $date;
            }
        }

        return new self($daysWithGaps, $daysWithoutMeasurement);
    }
}
