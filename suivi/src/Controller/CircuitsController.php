<?php

declare(strict_types=1);

namespace App\Controller;

use App\Analysis\Circuits;
use App\Analysis\Minute;
use App\Entity\Reading;
use App\Monitoring\Charts;
use App\Monitoring\HeatingCurve;
use App\Repository\DayRepository;
use App\Repository\MeasurementRepository;
use App\Repository\ReadingRepository;
use App\Repository\SettingChangeRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class CircuitsController extends AbstractController
{
    private const int DAYS = 30;
    private const int SCATTER_DAYS = 7;

    #[Route('/circuits', name: 'app_circuits', methods: ['GET'])]
    public function index(
        DayRepository $days,
        ReadingRepository $readings,
        SettingChangeRepository $settingChanges,
        MeasurementRepository $measurements,
        Charts $charts,
    ): Response {
        $reading = $readings->latest();
        $lastMeasurement = $measurements->lastRecordedAt();
        $curves = [];
        $starts = [];
        foreach (Circuits::NUMBERS as $number) {
            $curves[$number] = $reading instanceof Reading ? HeatingCurve::from($reading, $number) : null;
            if ($curves[$number] instanceof HeatingCurve && $lastMeasurement instanceof \DateTimeImmutable) {
                $start = $lastMeasurement->modify(\sprintf('-%d days', self::SCATTER_DAYS));
                $settingChange = $settingChanges->latestWhoseVariableStartsWith(HeatingCurve::prefix($number))?->getEffectiveAt();
                $starts[$number] = $settingChange instanceof \DateTimeImmutable && $settingChange > $start ? $settingChange : $start;
            }
        }
        $data = [] === $starts || !$lastMeasurement instanceof \DateTimeImmutable ? [] : $measurements->between(min($starts), $lastMeasurement->modify('+1 minute'));

        $circuits = [];
        foreach ($curves as $number => $curve) {
            $since = $starts[$number] ?? null;
            $comparison = !$curve instanceof HeatingCurve || !$since instanceof \DateTimeImmutable ? null : $curve->compare(array_values(array_filter($data, static fn (Minute $measurement): bool => $measurement->recordedAt >= $since)));
            $circuits[$number] = [
                'curve' => $curve,
                'comparison' => $comparison,
                'since' => $since,
                'pending' => $since instanceof \DateTimeImmutable && $lastMeasurement instanceof \DateTimeImmutable && $since >= $lastMeasurement,
                'chart' => !$curve instanceof HeatingCurve || null === $comparison ? null : $charts->heatingCurve($curve, $comparison['points']),
            ];
        }

        return $this->render('circuits/index.html.twig', [
            'days' => array_reverse($days->latest(self::DAYS)),
            'circuits' => $circuits,
            'scatterDays' => self::SCATTER_DAYS,
        ]);
    }
}
