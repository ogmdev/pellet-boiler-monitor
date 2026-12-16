<?php

declare(strict_types=1);

namespace App\Analysis;

use App\Entity\Cycle;

final class CycleDetector
{
    /**
     * @param list<Minute> $measurements
     *
     * @return list<Cycle>
     */
    public function detect(array $measurements): array
    {
        $cycles = [];
        $current = null;
        $previous = null;
        $statusBeforeSuction = null;

        foreach ($measurements as $measurement) {
            $status = $measurement->status;
            $phase = Phase::fromStatus($status);

            if (null !== $current && Phase::Suction === $previous && Phase::isStart($status, $statusBeforeSuction)) {
                $cycles[] = $this->cycle($current);
                $current = null;
            }

            if ($phase->isRunning() && null === $current && $previous instanceof Phase && !$previous->isRunning()) {
                $current = [
                    'start' => $measurement->recordedAt,
                    'last' => $measurement->recordedAt,
                    'ignition' => 0,
                    'combustion' => 0,
                    'burnout' => 0,
                    'boilerStart' => $measurement->boilerTemperature,
                    'boilerEnd' => $measurement->boilerTemperature,
                    'flameMax' => null,
                    'starts' => 0,
                    'draughts' => [],
                    'draughtSetpoints' => [],
                ];
            }

            if (null !== $current && $phase->isRunning() && Phase::isStart($status, $statusBeforeSuction)) {
                ++$current['starts'];
            }

            if (null !== $current) {
                if ($phase->isRunning()) {
                    ++$current[match ($phase) {
                        Phase::Ignition => 'ignition',
                        Phase::Combustion => 'combustion',
                        default => 'burnout',
                    }];
                    $current['last'] = $measurement->recordedAt;
                    $current['boilerEnd'] = $measurement->boilerTemperature;
                    if (Phase::Combustion === $phase && null !== $measurement->draught && null !== $measurement->draughtSetpoint) {
                        $current['draughts'][] = $measurement->draught;
                        $current['draughtSetpoints'][] = $measurement->draughtSetpoint;
                    }
                    if (null !== $measurement->flameTemperature) {
                        $current['flameMax'] = max($current['flameMax'] ?? $measurement->flameTemperature, $measurement->flameTemperature);
                    }
                } elseif (Phase::Suction !== $phase) {
                    $cycles[] = $this->cycle($current);
                    $current = null;
                }
            }

            $previous = $phase;
            if (Phase::Suction !== $phase) {
                $statusBeforeSuction = $status;
            }
        }

        if (null !== $current) {
            $cycles[] = $this->cycle($current);
        }

        return $cycles;
    }

    /**
     * @param array{start: \DateTimeImmutable, last: \DateTimeImmutable, ignition: int, combustion: int, burnout: int, boilerStart: ?float, boilerEnd: ?float, flameMax: ?float, starts: int, draughts: list<float>, draughtSetpoints: list<float>} $current
     */
    private function cycle(array $current): Cycle
    {
        return new Cycle(
            $current['start'],
            $current['last'],
            $current['ignition'],
            $current['combustion'],
            $current['burnout'],
            $current['boilerStart'],
            $current['boilerEnd'],
            $current['flameMax'],
            $current['starts'],
            Calc::average($current['draughts']),
            Calc::average($current['draughtSetpoints']),
        );
    }
}
