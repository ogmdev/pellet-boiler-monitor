<?php

declare(strict_types=1);

namespace App\Controller;

use App\Monitoring\BoilerClock;
use App\Monitoring\Charts;
use App\Monitoring\MeasurementGaps;
use App\Monitoring\SettingChangeCounts;
use App\Monitoring\StockEstimator;
use App\Repository\DayRepository;
use App\Repository\MeasurementRepository;
use App\Repository\ReadingRepository;
use App\Repository\SettingChangeRepository;
use App\Touch\TouchVariables;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class DashboardController extends AbstractController
{
    private const int DAYS = 30;
    public const int MAX_MINUTES_WITHOUT_MEASUREMENT = 240;

    #[Route('/', name: 'app_dashboard', methods: ['GET'])]
    public function index(
        DayRepository $days,
        ReadingRepository $readings,
        SettingChangeRepository $settingChanges,
        MeasurementRepository $measurements,
        Charts $charts,
        BoilerClock $boilerClock,
        StockEstimator $estimator,
        SettingChangeCounts $settingChangeCounts,
        ClockInterface $clock,
    ): Response {
        $latestDays = $days->latest(self::DAYS);
        $recent = $settingChanges->mostRecent(5);
        $controllerClockOffset = $boilerClock->controllerClockOffset();
        $lastMeasurement = $measurements->lastRecordedAt();
        $secondsWithoutMeasurement = $lastMeasurement instanceof \DateTimeImmutable ? $clock->now()->getTimestamp() - $lastMeasurement->getTimestamp() : null;
        $settingChangesPerDay = [] === $latestDays ? [] : $settingChangeCounts->perDaySince($latestDays[0]->getDate());
        $gaps = MeasurementGaps::atTheEndOf($latestDays);

        return $this->render('dashboard/index.html.twig', [
            'days' => array_reverse($latestDays),
            'reading' => $readings->latest(),
            'lastMeasurement' => $lastMeasurement,
            'measurementsOverdue' => null !== $secondsWithoutMeasurement && $secondsWithoutMeasurement > 60 * self::MAX_MINUTES_WITHOUT_MEASUREMENT ? intdiv($secondsWithoutMeasurement, 3600) : null,
            'gaps' => $gaps->daysWithGaps,
            'daysWithoutMeasurement' => $gaps->daysWithoutMeasurement,
            'settingChangesPerDay' => $settingChangesPerDay,
            'stock' => $estimator->estimate(),
            'logfileDelay' => $boilerClock->logfileDelay(),
            'clockDrift' => null !== $controllerClockOffset && BoilerClock::isDrifted($controllerClockOffset) ? $boilerClock->describe($controllerClockOffset) : null,
            'settingChanges' => $recent,
            'variables' => [
                'state' => TouchVariables::BOILER_STATE,
                'boiler' => TouchVariables::BOILER_TEMPERATURE,
                'outdoor' => TouchVariables::OUTDOOR_TEMPERATURE,
                'faults' => TouchVariables::FAULTS,
                'starts' => TouchVariables::STARTS,
            ],
            'charts' => [] === $latestDays ? null : $charts->perDay($latestDays, ($recent[0] ?? null)?->getEffectiveAt(), array_keys($settingChangesPerDay)),
        ]);
    }
}
