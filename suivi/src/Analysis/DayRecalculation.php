<?php

declare(strict_types=1);

namespace App\Analysis;

use App\Entity\Day;
use App\Entity\DhwCharge;
use App\Repository\DayRepository;
use App\Repository\MeasurementRepository;
use App\Repository\ReadingRepository;
use App\Touch\BoilerTimezone;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DayRecalculation
{
    public function __construct(
        private DayRepository $days,
        private ReadingRepository $readings,
        private MeasurementRepository $measurements,
        private EntityManagerInterface $entityManager,
        private BoilerTimezone $timezone,
    ) {
    }

    /**
     * @param list<DhwCharge> $chargesAroundTheDay
     */
    public function recalculate(DayWindow $window, array $chargesAroundTheDay): bool
    {
        $date = $window->start->format('Y-m-d');
        $day = $this->days->find($date);
        $measurements = $window->measurementsOfTheDay();
        if ([] === $measurements) {
            if (null !== $day) {
                $this->entityManager->remove($day);
            }

            return false;
        }

        $day ??= new Day(new \DateTimeImmutable($date));
        $day->update(DaySummary::of($measurements, $window->burnerStatusBeforeTheDay(), $chargesAroundTheDay));
        $day->updateDetails(
            Circuits::summary($measurements, FlowLimits::from($this->readings->around($window->start, $window->end))),
            TimeSlots::forDay($measurements, $this->timezone),
            Gaps::forDay([
                $this->measurements->lastRecordedBefore($window->start),
                ...array_map(static fn (Minute $minute): \DateTimeImmutable => $minute->recordedAt, $measurements),
                $this->measurements->firstRecordedFrom($window->end),
            ], $window->start, $window->end, $this->timezone),
        );
        $this->entityManager->persist($day);

        return true;
    }
}
