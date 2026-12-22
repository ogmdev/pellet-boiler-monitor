<?php

declare(strict_types=1);

namespace App\Monitoring;

use App\Analysis\Circuits;
use App\Analysis\Minute;
use App\Entity\Reading;
use App\Repository\MeasurementRepository;
use App\Repository\ReadingRepository;
use App\Repository\SettingChangeRepository;

final readonly class CurveComparisons
{
    public const int SCATTER_DAYS = 7;

    public function __construct(
        private ReadingRepository $readings,
        private SettingChangeRepository $settingChanges,
        private MeasurementRepository $measurements,
    ) {
    }

    /**
     * @return array<int, CurveComparison>
     */
    public function perCircuit(): array
    {
        $reading = $this->readings->latest();
        $lastMeasurement = $this->measurements->lastRecordedAt();
        $curves = [];
        $starts = [];
        foreach (Circuits::NUMBERS as $number) {
            $curves[$number] = $reading instanceof Reading ? HeatingCurve::from($reading, $number) : null;
            if ($curves[$number] instanceof HeatingCurve && $lastMeasurement instanceof \DateTimeImmutable) {
                $start = $lastMeasurement->modify(\sprintf('-%d days', self::SCATTER_DAYS));
                $settingChange = $this->settingChanges->latestWhoseVariableStartsWith(HeatingCurve::prefix($number))?->getEffectiveAt();
                $starts[$number] = $settingChange instanceof \DateTimeImmutable && $settingChange > $start ? $settingChange : $start;
            }
        }
        $data = [] === $starts || !$lastMeasurement instanceof \DateTimeImmutable ? [] : $this->measurements->between(min($starts), $lastMeasurement->modify('+1 minute'));

        $comparisons = [];
        foreach ($curves as $number => $curve) {
            $since = $starts[$number] ?? null;
            $comparisons[$number] = new CurveComparison(
                $curve,
                !$curve instanceof HeatingCurve || !$since instanceof \DateTimeImmutable ? null : $curve->compare(array_values(array_filter($data, static fn (Minute $measurement): bool => $measurement->recordedAt >= $since))),
                $since,
                $since instanceof \DateTimeImmutable && $lastMeasurement instanceof \DateTimeImmutable && $since >= $lastMeasurement,
            );
        }

        return $comparisons;
    }
}
