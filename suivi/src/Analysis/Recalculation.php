<?php

declare(strict_types=1);

namespace App\Analysis;

use App\Entity\Cycle;
use App\Entity\Day;
use App\Entity\DhwCharge;
use App\Repository\CycleRepository;
use App\Repository\DayRepository;
use App\Repository\DhwChargeRepository;
use App\Repository\MeasurementRepository;
use App\Repository\ReadingRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class Recalculation
{
    private const string MARGIN = 'PT3H';
    public const float DEGREE_HOURS_BASE = 18.0;

    public function __construct(
        private MeasurementRepository $measurements,
        private CycleRepository $cycles,
        private DayRepository $days,
        private CycleDetector $detector,
        private DhwChargeRepository $charges,
        private ReadingRepository $readings,
        private DhwChargeDetector $chargeDetector,
        private EntityManagerInterface $entityManager,
        #[Autowire(env: 'TOUCH_TIMEZONE')]
        private string $timezone,
    ) {
    }

    public function recalculate(\DateTimeImmutable $start, \DateTimeImmutable $end): int
    {
        $timezone = new \DateTimeZone($this->timezone);
        $margin = new \DateInterval(self::MARGIN);
        $day = $start->setTimezone($timezone)->setTime(0, 0);
        $last = $end->setTimezone($timezone)->setTime(0, 0);
        $count = 0;

        while ($day <= $last) {
            $nextDay = $day->modify('+1 day');
            $measurements = $this->measurements->between($day->sub($margin), $nextDay->add($margin));
            $withinDay = array_values(array_filter($measurements, static fn (Minute $m): bool => $m->recordedAt >= $day && $m->recordedAt < $nextDay));
            $previousDay = array_filter($measurements, static fn (Minute $m): bool => $m->recordedAt < $day && Phase::Suction !== Phase::fromStatus($m->status));

            $this->cycles->deleteStartedBetween($day, $nextDay);
            $cycles = array_values(array_filter(
                $this->detector->detect($measurements),
                static fn (Cycle $cycle): bool => $cycle->getStartedAt() >= $day && $cycle->getStartedAt() < $nextDay,
            ));
            foreach ($cycles as $cycle) {
                $this->entityManager->persist($cycle);
            }

            $this->charges->deleteStartedBetween($day, $nextDay);
            $charges = $this->chargeDetector->detect($measurements);
            foreach ($charges as $charge) {
                if ($charge->getStartedAt() >= $day && $charge->getStartedAt() < $nextDay) {
                    $this->entityManager->persist($charge);
                }
            }

            $date = new \DateTimeImmutable($day->format('Y-m-d'));
            $entity = $this->days->find($date->format('Y-m-d'));
            if ([] === $withinDay) {
                if (null !== $entity) {
                    $this->entityManager->remove($entity);
                }
            } else {
                $entity ??= new Day($date);
                $entity->update(self::summary($withinDay, [] === $previousDay ? null : array_last($previousDay)->status, $charges));
                $entity->updateDetails(
                    Circuits::summary($withinDay, FlowLimits::from($this->readings->around($day, $nextDay))),
                    TimeSlots::forDay($withinDay, $timezone),
                    Gaps::forDay([
                        $this->measurements->lastRecordedBefore($day),
                        ...array_map(static fn (Minute $m): \DateTimeImmutable => $m->recordedAt, $withinDay),
                        $this->measurements->firstRecordedFrom($nextDay),
                    ], $day, $nextDay, $timezone),
                );
                $this->entityManager->persist($entity);
                ++$count;
            }

            $day = $nextDay;
        }

        $this->entityManager->flush();

        return $count;
    }

    /**
     * @param non-empty-list<Minute> $measurements
     * @param list<DhwCharge>        $charges
     *
     * @return array{minutes: int, outdoorTemperatureAverage: ?float, outdoorTemperatureMin: ?float, outdoorTemperatureMax: ?float, boilerTemperatureAverage: ?float, starts: int, ignitionMinutes: int, combustionMinutes: int, burnoutMinutes: int, circuitPumpMinutes: int, dhwPumpMinutes: int, totalAuger: float, ignitionAuger: float, combustionAuger: float, burnoutAuger: float, degreeHours: ?float, dhwCharges: int, dhwStarts: int, dhwTemperatureMin: ?float, dhwTemperatureMax: ?float, combustionDraught: ?float, combustionDraughtSetpoint: ?float}
     */
    public static function summary(array $measurements, ?int $previousStatus, array $charges = []): array
    {
        $phases = array_count_values(array_map(static fn (Minute $m): string => Phase::fromStatus($m->status)->value, $measurements));
        $outdoor = self::values($measurements, static fn (Minute $m): ?float => $m->outdoorTemperature);
        $boiler = self::values($measurements, static fn (Minute $m): ?float => $m->boilerTemperature);
        $dhw = self::values($measurements, static fn (Minute $m): ?float => $m->dhw);
        $combustion = array_values(array_filter($measurements, static fn (Minute $m): bool => Phase::Combustion === Phase::fromStatus($m->status) && null !== $m->draught && null !== $m->draughtSetpoint));
        $auger = array_fill_keys(array_map(static fn (Phase $phase): string => $phase->value, Phase::cases()), 0.0);
        $starts = 0;
        $dhwStarts = 0;
        foreach ($measurements as $measurement) {
            $status = $measurement->status;
            $phase = Phase::fromStatus($status);
            if (Phase::isStart($status, $previousStatus)) {
                ++$starts;
                if ([] !== array_filter($charges, static fn (DhwCharge $charge): bool => $measurement->recordedAt >= $charge->getDemandedAt() && $measurement->recordedAt <= $charge->getEndedAt())) {
                    ++$dhwStarts;
                }
            }
            if (Phase::Suction !== $phase) {
                $previousStatus = $status;
            }
            $period = (float) $measurement->auger + (float) $measurement->augerPause;
            if ($period > 0) {
                $auger[$phase->value] += 60 * (float) $measurement->auger / $period;
            }
        }

        return [
            'minutes' => \count($measurements),
            'outdoorTemperatureAverage' => Calc::average($outdoor),
            'outdoorTemperatureMin' => [] === $outdoor ? null : min($outdoor),
            'outdoorTemperatureMax' => [] === $outdoor ? null : max($outdoor),
            'boilerTemperatureAverage' => Calc::average($boiler),
            'starts' => $starts,
            'ignitionMinutes' => $phases[Phase::Ignition->value] ?? 0,
            'combustionMinutes' => $phases[Phase::Combustion->value] ?? 0,
            'burnoutMinutes' => $phases[Phase::Burnout->value] ?? 0,
            'circuitPumpMinutes' => \count(array_filter($measurements, static fn (Minute $m): bool => $m->pump1 || $m->pump2)),
            'dhwPumpMinutes' => \count(array_filter($measurements, static fn (Minute $m): bool => $m->dhwPump)),
            'totalAuger' => round(array_sum($auger), 1),
            'ignitionAuger' => round($auger[Phase::Ignition->value], 1),
            'combustionAuger' => round($auger[Phase::Combustion->value], 1),
            'burnoutAuger' => round($auger[Phase::Burnout->value], 1),
            'degreeHours' => [] === $outdoor ? null : round(array_sum(array_map(static fn (float $t): float => max(0.0, self::DEGREE_HOURS_BASE - $t), $outdoor)) / \count($outdoor) * \count($measurements) / 60, 1),
            'dhwCharges' => \count(array_filter($charges, static fn (DhwCharge $charge): bool => $charge->getStartedAt() >= $measurements[0]->recordedAt && $charge->getStartedAt() <= array_last($measurements)->recordedAt)),
            'dhwStarts' => $dhwStarts,
            'dhwTemperatureMin' => [] === $dhw ? null : min($dhw),
            'dhwTemperatureMax' => [] === $dhw ? null : max($dhw),
            'combustionDraught' => Calc::average(self::values($combustion, static fn (Minute $m): ?float => $m->draught)),
            'combustionDraughtSetpoint' => Calc::average(self::values($combustion, static fn (Minute $m): ?float => $m->draughtSetpoint)),
        ];
    }

    /**
     * @param list<Minute>             $measurements
     * @param \Closure(Minute): ?float $value
     *
     * @return list<float>
     */
    private static function values(array $measurements, \Closure $value): array
    {
        return array_values(array_filter(array_map($value, $measurements), static fn (?float $v): bool => null !== $v));
    }
}
