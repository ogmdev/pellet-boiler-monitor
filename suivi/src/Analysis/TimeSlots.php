<?php

declare(strict_types=1);

namespace App\Analysis;

final class TimeSlots
{
    public const array SERIES = ['heating1', 'heating2', 'dhw'];
    public const array STEPPED_SERIES = ['heating1', 'heating2'];
    public const float THRESHOLD = 0.5;

    /**
     * @param list<Minute> $measurements
     *
     * @return array<string, array{low: float, slots: list<array{start: string, end: string, setpoint: float}>}>
     */
    public static function forDay(array $measurements, \DateTimeZone $timezone): array
    {
        $result = [];
        foreach (self::SERIES as $key) {
            $points = [];
            foreach ($measurements as $measurement) {
                $setpoint = self::setpoint($key, $measurement);
                if (null !== $setpoint) {
                    $points[] = [$measurement->recordedAt, $setpoint];
                }
            }
            if ([] === $points) {
                continue;
            }
            $low = min(array_column($points, 1));
            $slots = [];
            $current = null;
            foreach ($points as [$recordedAt, $value]) {
                if (null !== $current && \in_array($key, self::STEPPED_SERIES, true) && abs($value - $current['setpoint']) > self::THRESHOLD) {
                    $slots[] = self::slot($current, $timezone);
                    $current = null;
                }
                if ($value > $low + self::THRESHOLD) {
                    $current ??= ['start' => $recordedAt, 'end' => $recordedAt, 'setpoint' => $value];
                    $current['end'] = $recordedAt;
                    $current['setpoint'] = max($current['setpoint'], $value);
                }
            }
            if (null !== $current) {
                $slots[] = self::slot($current, $timezone);
            }
            $result[$key] = ['low' => $low, 'slots' => $slots];
        }

        return $result;
    }

    /**
     * @param value-of<self::SERIES> $key
     */
    private static function setpoint(string $key, Minute $measurement): ?float
    {
        return match ($key) {
            'heating1' => $measurement->roomSetpoint1,
            'heating2' => $measurement->roomSetpoint2,
            'dhw' => $measurement->dhwSetpoint,
        };
    }

    /**
     * @param array{low: float, slots: list<array{start: string, end: string, setpoint: float}>} $schedule
     */
    public static function describe(array $schedule): string
    {
        if ([] === $schedule['slots']) {
            return \sprintf('constante à %s °C', self::formatTemperature($schedule['low']));
        }

        return implode(', ', array_map(
            static fn (array $slot): string => \sprintf('%s–%s à %s °C', $slot['start'], $slot['end'], self::formatTemperature($slot['setpoint'])),
            $schedule['slots'],
        )).\sprintf(', sinon %s °C', self::formatTemperature($schedule['low']));
    }

    /**
     * @param array{start: \DateTimeImmutable, end: \DateTimeImmutable, setpoint: float} $current
     *
     * @return array{start: string, end: string, setpoint: float}
     */
    private static function slot(array $current, \DateTimeZone $timezone): array
    {
        return [
            'start' => $current['start']->setTimezone($timezone)->format('H:i'),
            'end' => $current['end']->modify('+1 minute')->setTimezone($timezone)->format('H:i'),
            'setpoint' => $current['setpoint'],
        ];
    }

    private static function formatTemperature(float $value): string
    {
        return str_replace('.', ',', (string) round($value, 1));
    }
}
