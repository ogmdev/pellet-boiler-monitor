<?php

declare(strict_types=1);

namespace App\Monitoring;

use App\Entity\Reading;
use App\Repository\MeasurementRepository;
use App\Repository\ReadingRepository;
use App\Touch\BoilerTimezone;
use App\Touch\TouchVariables;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class BoilerClock
{
    public const int CONTROLLER_THRESHOLD_SECONDS = 300;

    public function __construct(
        private MeasurementRepository $measurements,
        private ReadingRepository $readings,
        private BoilerTimezone $timezone,
        private TranslatorInterface $translator,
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

        return (int) round($instant->getTimestamp() + $this->timezone->getOffset($instant) - $time);
    }

    public static function isDrifted(int $seconds): bool
    {
        return abs($seconds) >= self::CONTROLLER_THRESHOLD_SECONDS;
    }

    public function describe(int $seconds): string
    {
        $duration = abs($seconds);
        if ($duration < 120) {
            return $seconds >= 0 ? $this->translator->trans('clock.late_seconds', ['seconds' => $duration]) : $this->translator->trans('clock.early_seconds', ['seconds' => $duration]);
        }

        return $seconds >= 0 ? $this->translator->trans('clock.late_minutes', ['minutes' => intdiv($duration, 60)]) : $this->translator->trans('clock.early_minutes', ['minutes' => intdiv($duration, 60)]);
    }
}
