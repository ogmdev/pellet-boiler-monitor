<?php

declare(strict_types=1);

namespace App\Analysis;

use App\Entity\DhwCharge;

final readonly class DaySummary
{
    public const float DEGREE_HOURS_BASE = 18.0;

    public function __construct(
        public int $minutes,
        public ?float $outdoorTemperatureAverage,
        public ?float $outdoorTemperatureMin,
        public ?float $outdoorTemperatureMax,
        public ?float $boilerTemperatureAverage,
        public int $starts,
        public int $ignitionMinutes,
        public int $combustionMinutes,
        public int $burnoutMinutes,
        public int $circuitPumpMinutes,
        public int $dhwPumpMinutes,
        public float $totalAuger,
        public float $ignitionAuger,
        public float $combustionAuger,
        public float $burnoutAuger,
        public ?float $degreeHours,
        public int $dhwCharges,
        public int $dhwStarts,
        public ?float $dhwTemperatureMin,
        public ?float $dhwTemperatureMax,
        public ?float $combustionDraught,
        public ?float $combustionDraughtSetpoint,
    ) {
    }

    /**
     * @param non-empty-list<Minute> $measurements
     * @param list<DhwCharge>        $charges
     */
    public static function of(array $measurements, ?int $previousStatus, array $charges = []): self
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

        return new self(
            minutes: \count($measurements),
            outdoorTemperatureAverage: Calc::average($outdoor),
            outdoorTemperatureMin: [] === $outdoor ? null : min($outdoor),
            outdoorTemperatureMax: [] === $outdoor ? null : max($outdoor),
            boilerTemperatureAverage: Calc::average($boiler),
            starts: $starts,
            ignitionMinutes: $phases[Phase::Ignition->value] ?? 0,
            combustionMinutes: $phases[Phase::Combustion->value] ?? 0,
            burnoutMinutes: $phases[Phase::Burnout->value] ?? 0,
            circuitPumpMinutes: \count(array_filter($measurements, static fn (Minute $m): bool => $m->pump1 || $m->pump2)),
            dhwPumpMinutes: \count(array_filter($measurements, static fn (Minute $m): bool => $m->dhwPump)),
            totalAuger: round(array_sum($auger), 1),
            ignitionAuger: round($auger[Phase::Ignition->value], 1),
            combustionAuger: round($auger[Phase::Combustion->value], 1),
            burnoutAuger: round($auger[Phase::Burnout->value], 1),
            degreeHours: [] === $outdoor ? null : round(array_sum(array_map(static fn (float $t): float => max(0.0, self::DEGREE_HOURS_BASE - $t), $outdoor)) / \count($outdoor) * \count($measurements) / 60, 1),
            dhwCharges: \count(array_filter($charges, static fn (DhwCharge $charge): bool => $charge->getStartedAt() >= $measurements[0]->recordedAt && $charge->getStartedAt() <= array_last($measurements)->recordedAt)),
            dhwStarts: $dhwStarts,
            dhwTemperatureMin: [] === $dhw ? null : min($dhw),
            dhwTemperatureMax: [] === $dhw ? null : max($dhw),
            combustionDraught: Calc::average(self::values($combustion, static fn (Minute $m): ?float => $m->draught)),
            combustionDraughtSetpoint: Calc::average(self::values($combustion, static fn (Minute $m): ?float => $m->draughtSetpoint)),
        );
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
