<?php

declare(strict_types=1);

namespace App\Monitoring;

use App\Analysis\Calc;
use App\Analysis\Minute;
use App\Entity\Day;

final readonly class LegionellaRise
{
    public const float RISE_THRESHOLD = 60.0;
    public const int SLOPE_MINUTES = 30;
    private const float MINIMUM_SLOPE = 0.01;

    public static function detectionThreshold(float $target): float
    {
        return min($target, self::RISE_THRESHOLD);
    }

    private function __construct(
        public Day $day,
        public float $maximum,
        public string $maximumAt,
        public ?string $reachedAt,
        public ?string $slotEnd,
        public ?float $slopeKPerMinute,
        public ?int $missingMinutes,
        public ?int $marginMinutes,
        public int $minutesAboveThreshold,
    ) {
    }

    /**
     * @param list<Minute> $measurements
     */
    public static function from(Day $day, array $measurements, \DateTimeZone $timezone, float $target): ?self
    {
        $points = [];
        foreach ($measurements as $measurement) {
            if (null !== $measurement->dhw) {
                $points[] = ['recordedAt' => $measurement->recordedAt, 'dhw' => $measurement->dhw];
            }
        }
        if ([] === $points) {
            return null;
        }
        $peak = $points[0];
        $reached = null;
        foreach ($points as $point) {
            if ($point['dhw'] > $peak['dhw']) {
                $peak = $point;
            }
            if (null === $reached && $point['dhw'] >= $target) {
                $reached = $point['recordedAt'];
            }
        }
        $maximum = $peak['dhw'];
        if ($maximum < self::detectionThreshold($target)) {
            return null;
        }

        $instant = $peak['recordedAt'];
        $before = null;
        foreach ($points as $point) {
            if ($point['recordedAt'] <= $instant->modify(\sprintf('-%d minutes', self::SLOPE_MINUTES))) {
                $before = $point;
            }
        }
        $slope = null === $before ? null : round(($maximum - $before['dhw']) / max(1, intdiv($instant->getTimestamp() - $before['recordedAt']->getTimestamp(), 60)), 3);

        $time = $instant->setTimezone($timezone)->format('H:i');
        $slotEnd = null;
        foreach ($day->slot('dhw')->slots ?? [] as $slot) {
            if ($slot->start <= $time) {
                $slotEnd = $slot->end;
            }
        }
        $reachedAt = $reached?->setTimezone($timezone)->format('H:i');

        return new self(
            $day,
            $maximum,
            $time,
            $reachedAt,
            $slotEnd,
            $slope,
            null === $reached && null !== $slope && $slope >= self::MINIMUM_SLOPE ? (int) ceil(round(($target - $maximum) / $slope, 6)) : null,
            null === $reachedAt || null === $slotEnd ? null : max(0, Calc::endMinutes($slotEnd) - Calc::minutes($reachedAt)),
            \count(array_filter($points, static fn (array $point): bool => $point['dhw'] >= self::RISE_THRESHOLD)),
        );
    }
}
