<?php

declare(strict_types=1);

namespace App\Monitoring;

use App\Analysis\Minute;
use App\Analysis\Phase;

final class PhaseTimeline
{
    /**
     * @param list<Minute> $measurements
     *
     * @return list<array{start: float, end: float, phase: Phase}>
     */
    public static function segments(array $measurements, \DateTimeImmutable $dayStart): array
    {
        $segments = [];
        $current = null;
        foreach ($measurements as $measurement) {
            $phase = Phase::fromStatus($measurement->status);
            $minute = ($measurement->recordedAt->getTimestamp() - $dayStart->getTimestamp()) / 60;
            if (null !== $current && $current['phase'] === $phase) {
                $current['end'] = $minute + 1;
                continue;
            }
            if (null !== $current) {
                $segments[] = $current;
            }
            $current = ['start' => $minute, 'end' => $minute + 1, 'phase' => $phase];
        }
        if (null !== $current) {
            $segments[] = $current;
        }

        return array_values(array_filter($segments, static fn (array $segment): bool => Phase::Off !== $segment['phase']));
    }
}
