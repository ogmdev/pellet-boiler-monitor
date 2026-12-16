<?php

declare(strict_types=1);

namespace App\Monitoring;

use App\Entity\Reading;
use App\Repository\MeasurementRepository;
use App\Repository\ReadingRepository;
use App\Touch\TouchVariables;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class BoilerClock
{
    public const int CONTROLLER_THRESHOLD_SECONDS = 300;

    public function __construct(
        private MeasurementRepository $measurements,
        private ReadingRepository $readings,
        #[Autowire(env: 'TOUCH_TIMEZONE')]
        private string $timezone,
    ) {
    }

    public function logfileDelay(): ?int
    {
        $reading = $this->readings->latest();
        $lastMeasurement = $this->measurements->lastRecordedAt();
        if (!$reading instanceof Reading || !$lastMeasurement instanceof \DateTimeImmutable) {
            return null;
        }

        return intdiv($reading->getRecordedAt()->getTimestamp() - $lastMeasurement->getTimestamp(), 60);
    }

    public function controllerClockOffset(?Reading $reading = null): ?int
    {
        $reading ??= $this->readings->latest();
        $time = $reading?->value(TouchVariables::CLOCK);
        if (!$reading instanceof Reading || !\is_float($time)) {
            return null;
        }
        $instant = $reading->getRecordedAt();

        return (int) round($instant->getTimestamp() + new \DateTimeZone($this->timezone)->getOffset($instant) - $time);
    }

    public static function isDrifted(int $seconds): bool
    {
        return abs($seconds) >= self::CONTROLLER_THRESHOLD_SECONDS;
    }

    public static function describe(int $seconds): string
    {
        $direction = $seconds >= 0 ? 'retard' : 'avance';
        $duration = abs($seconds);

        return $duration < 120 ? \sprintf('%s de %d s', $direction, $duration) : \sprintf('%s de %d min', $direction, intdiv($duration, 60));
    }
}
