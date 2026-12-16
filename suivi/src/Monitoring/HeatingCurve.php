<?php

declare(strict_types=1);

namespace App\Monitoring;

use App\Analysis\Minute;
use App\Entity\Reading;

final readonly class HeatingCurve
{
    public const float REFERENCE_OUTDOOR_TEMPERATURE = 15.0;
    public const float REFERENCE_ROOM_TEMPERATURE = 20.0;

    /**
     * @param 1|2 $circuit
     */
    public function __construct(
        public int $circuit,
        public float $slope,
        public float $footPoint,
        public float $comfort,
        public float $reduced,
        public float $minimum,
        public float $maximum,
        public ?float $comfortLimit,
        public ?float $reducedLimit,
    ) {
    }

    public static function prefix(int $circuit): string
    {
        return \sprintf('CAPPL:LOCAL.hk[%d].', $circuit - 1);
    }

    /**
     * @param 1|2 $circuit
     */
    public static function from(Reading $reading, int $circuit): ?self
    {
        $values = [];
        foreach (['heizkurve_steigung', 'heizkurve_fusspunkt', 'raumtemp_heizen', 'raumtemp_absenken', 'vorlauftemp_min', 'vorlauftemp_max'] as $name) {
            $value = $reading->value(self::prefix($circuit).$name);
            if (!\is_float($value)) {
                return null;
            }
            $values[] = $value;
        }
        $comfortLimit = $reading->value(self::prefix($circuit).'heizgrenze_heizen');
        $reducedLimit = $reading->value(self::prefix($circuit).'heizgrenze_absenken');

        return new self($circuit, ...$values, comfortLimit: \is_float($comfortLimit) ? $comfortLimit : null, reducedLimit: \is_float($reducedLimit) ? $reducedLimit : null);
    }

    public function setpoint(float $outdoor, float $room): float
    {
        $curve = $this->footPoint + $this->slope * (self::REFERENCE_OUTDOOR_TEMPERATURE - $outdoor) + ($room - self::REFERENCE_ROOM_TEMPERATURE) * (1 + $this->slope);

        return max($this->minimum, min($this->maximum, $curve));
    }

    public function isComfort(float $room): bool
    {
        return $room >= ($this->comfort + $this->reduced) / 2;
    }

    /**
     * @param list<Minute> $measurements
     *
     * @return array{points: list<array{x: float, y: float, comfort: bool}>, medianDeviation: ?float, minutes: int}
     */
    public function compare(array $measurements): array
    {
        $byHour = [];
        $deviations = [];
        foreach ($measurements as $measurement) {
            $flow = $measurement->flowSetpoint($this->circuit);
            $outdoor = $measurement->outdoorTemperature;
            $room = $measurement->roomSetpoint($this->circuit);
            if (!$measurement->pump($this->circuit) || null === $flow || null === $outdoor || null === $room) {
                continue;
            }
            $deviations[] = abs($flow - $this->setpoint($outdoor, $room));
            $key = $measurement->recordedAt->format('Y-m-d H').'|'.$room;
            $byHour[$key][] = [$outdoor, $flow, $room];
        }

        $points = [];
        foreach ($byHour as $minutes) {
            $points[] = [
                'x' => round(array_sum(array_column($minutes, 0)) / \count($minutes), 1),
                'y' => round(array_sum(array_column($minutes, 1)) / \count($minutes), 1),
                'comfort' => $this->isComfort($minutes[0][2]),
            ];
        }
        sort($deviations);

        return [
            'points' => $points,
            'medianDeviation' => [] === $deviations ? null : round($deviations[intdiv(\count($deviations), 2)], 2),
            'minutes' => \count($deviations),
        ];
    }
}
