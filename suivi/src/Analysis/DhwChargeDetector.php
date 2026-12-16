<?php

declare(strict_types=1);

namespace App\Analysis;

use App\Entity\DhwCharge;

final class DhwChargeDetector
{
    public const int MAX_DEMAND_MINUTES = 30;
    private const int MAX_GAP_SECONDS = 120;

    /**
     * @param list<Minute> $measurements
     *
     * @return list<DhwCharge>
     */
    public function detect(array $measurements): array
    {
        $charges = [];
        $current = null;
        $demand = [];
        $previousPump = null;
        $previousRecordedAt = null;
        $statusBeforeSuction = null;

        foreach ($measurements as $measurement) {
            $recordedAt = $measurement->recordedAt;
            if (null !== $previousRecordedAt && $recordedAt->getTimestamp() - $previousRecordedAt->getTimestamp() > self::MAX_GAP_SECONDS) {
                if (null !== $current) {
                    $charges[] = $this->charge($current);
                    $current = null;
                }
                $demand = [];
                $previousPump = null;
                $statusBeforeSuction = null;
            }

            $status = $measurement->status;
            $pump = $measurement->dhwPump;
            $start = Phase::isStart($status, $statusBeforeSuction);
            $burnerStatus = Phase::Suction === Phase::fromStatus($status) ? $statusBeforeSuction ?? $status : $status;

            if ($pump && null === $current && false === $previousPump) {
                $first = $demand[0] ?? ['recordedAt' => $recordedAt, 'status' => $burnerStatus];
                $current = [
                    'demand' => $first['recordedAt'],
                    'start' => $recordedAt,
                    'end' => $recordedAt,
                    'minutes' => 0,
                    'dhwStart' => $measurement->dhw,
                    'dhwEnd' => $measurement->dhw,
                    'boilerStart' => $measurement->boilerTemperature,
                    'boilerMin' => null,
                    'startPhase' => Phase::fromStatus($first['status']),
                    'starts' => \count(array_filter($demand, static fn (array $minute): bool => $minute['isStart'])),
                    'startsDuringPause' => 0,
                ];
            }

            if (null !== $current) {
                if ($pump) {
                    $current['starts'] += $current['startsDuringPause'] + ($start ? 1 : 0);
                    $current['startsDuringPause'] = 0;
                    ++$current['minutes'];
                    $current['end'] = $recordedAt;
                    $current['dhwEnd'] = $measurement->dhw;
                    if (null !== $measurement->boilerTemperature) {
                        $current['boilerMin'] = min($current['boilerMin'] ?? $measurement->boilerTemperature, $measurement->boilerTemperature);
                    }
                } elseif ($this->inDemand($measurement)) {
                    $current['startsDuringPause'] += $start ? 1 : 0;
                } else {
                    $charges[] = $this->charge($current);
                    $current = null;
                }
            }

            if (null === $current && !$pump && $this->inDemand($measurement)) {
                $demand[] = ['recordedAt' => $recordedAt, 'status' => $burnerStatus, 'isStart' => $start];
                $limit = $recordedAt->modify(\sprintf('-%d minutes', self::MAX_DEMAND_MINUTES));
                while ($demand[0]['recordedAt'] <= $limit) {
                    array_shift($demand);
                }
            } else {
                $demand = [];
            }

            $previousPump = $pump;
            $previousRecordedAt = $recordedAt;
            if (Phase::Suction !== Phase::fromStatus($status)) {
                $statusBeforeSuction = $status;
            }
        }

        if (null !== $current) {
            $charges[] = $this->charge($current);
        }

        return $charges;
    }

    private function inDemand(Minute $measurement): bool
    {
        return null !== $measurement->dhw && null !== $measurement->dhwSetpoint && $measurement->dhw < $measurement->dhwSetpoint;
    }

    /**
     * @param array{demand: \DateTimeImmutable, start: \DateTimeImmutable, end: \DateTimeImmutable, minutes: int, dhwStart: ?float, dhwEnd: ?float, boilerStart: ?float, boilerMin: ?float, startPhase: Phase, starts: int, startsDuringPause: int} $current
     */
    private function charge(array $current): DhwCharge
    {
        return new DhwCharge(
            $current['demand'],
            $current['start'],
            $current['end'],
            $current['minutes'],
            $current['dhwStart'],
            $current['dhwEnd'],
            $current['boilerStart'],
            $current['boilerMin'],
            $current['startPhase']->value,
            $current['starts'],
        );
    }
}
