<?php

declare(strict_types=1);

namespace App\Analysis;

final class Circuits
{
    public const array NUMBERS = [1, 2];
    public const float ON_TARGET_DEVIATION = 1.0;
    private const float LIMIT_TOLERANCE = 0.05;

    /**
     * @param list<Minute> $measurements
     *
     * @return array<int, array{pumpMinutes: int, averageSetpoint: ?float, averageFlow: ?float, averageDeviation: ?float, onTargetShare: ?float, boundedMinutes: int, minutesAtMinimum: ?int, minutesAtMaximum: ?int}>
     */
    public static function summary(array $measurements, FlowLimits $flowLimits): array
    {
        $summary = [];
        foreach (self::NUMBERS as $circuit) {
            $pump = 0;
            $setpoints = [];
            $flows = [];
            $deviations = [];
            $atMinimum = 0;
            $atMaximum = 0;
            $boundedMinutes = 0;
            foreach ($measurements as $measurement) {
                if (!$measurement->pump($circuit)) {
                    continue;
                }
                ++$pump;
                $flow = $measurement->flow($circuit);
                $setpoint = $measurement->flowSetpoint($circuit);
                if (null === $flow || null === $setpoint) {
                    continue;
                }
                $setpoints[] = $setpoint;
                $flows[] = $flow;
                $deviations[] = $flow - $setpoint;
                $limits = $flowLimits->at($circuit, $measurement->recordedAt);
                if (null !== $limits) {
                    ++$boundedMinutes;
                    $atMinimum += $setpoint <= $limits['min'] + self::LIMIT_TOLERANCE ? 1 : 0;
                    $atMaximum += $setpoint >= $limits['max'] - self::LIMIT_TOLERANCE ? 1 : 0;
                }
            }

            $summary[$circuit] = [
                'pumpMinutes' => $pump,
                'averageSetpoint' => Calc::average($setpoints),
                'averageFlow' => Calc::average($flows),
                'averageDeviation' => Calc::average($deviations),
                'onTargetShare' => [] === $deviations ? null : round(\count(array_filter($deviations, static fn (float $offset): bool => abs($offset) <= self::ON_TARGET_DEVIATION)) / \count($deviations), 3),
                'boundedMinutes' => $boundedMinutes,
                'minutesAtMinimum' => $boundedMinutes > 0 ? $atMinimum : null,
                'minutesAtMaximum' => $boundedMinutes > 0 ? $atMaximum : null,
            ];
        }

        return $summary;
    }
}
