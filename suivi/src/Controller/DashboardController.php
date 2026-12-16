<?php

declare(strict_types=1);

namespace App\Controller;

use App\Monitoring\BoilerClock;
use App\Monitoring\Charts;
use App\Monitoring\StockEstimator;
use App\Repository\DayRepository;
use App\Repository\MeasurementRepository;
use App\Repository\ReadingRepository;
use App\Repository\SettingChangeRepository;
use App\Touch\TouchVariables;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class DashboardController extends AbstractController
{
    private const int DAYS = 30;
    public const int GAP_DAYS = 7;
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
        #[Autowire(env: 'TOUCH_TIMEZONE')]
        string $timezone,
    ): Response {
        $latestDays = $days->latest(self::DAYS);
        $recent = $settingChanges->mostRecent(5);
        $controllerClockOffset = $boilerClock->controllerClockOffset();
        $lastMeasurement = $measurements->lastRecordedAt();
        $zone = new \DateTimeZone($timezone);
        $settingChangesPerDay = [];
        if ([] !== $latestDays) {
            $start = new \DateTimeImmutable($latestDays[0]->getDate()->format('Y-m-d'), $zone);
            foreach ($settingChanges->between($start, new \DateTimeImmutable('tomorrow', $zone)) as $settingChange) {
                $date = $settingChange->getEffectiveAt()->setTimezone($zone)->format('Y-m-d');
                $settingChangesPerDay[$date] = ($settingChangesPerDay[$date] ?? 0) + 1;
            }
        }
        $gaps = [];
        $daysWithoutMeasurement = [];
        if ([] !== $latestDays) {
            $byDate = [];
            foreach ($latestDays as $day) {
                $byDate[$day->getDate()->format('Y-m-d')] = $day;
            }
            $last = array_last($latestDays)->getDate();
            for ($offset = 0; $offset < self::GAP_DAYS; ++$offset) {
                $date = $last->modify(\sprintf('-%d days', $offset));
                $day = $byDate[$date->format('Y-m-d')] ?? null;
                if (null !== $day && [] !== $day->getGaps()) {
                    $gaps[] = $day;
                } elseif (null === $day && $date > $latestDays[0]->getDate()) {
                    $daysWithoutMeasurement[] = $date;
                }
            }
        }

        return $this->render('dashboard/index.html.twig', [
            'days' => array_reverse($latestDays),
            'reading' => $readings->latest(),
            'lastMeasurement' => $lastMeasurement,
            'measurementsOverdue' => $lastMeasurement instanceof \DateTimeImmutable && time() - $lastMeasurement->getTimestamp() > 60 * self::MAX_MINUTES_WITHOUT_MEASUREMENT ? intdiv(time() - $lastMeasurement->getTimestamp(), 3600) : null,
            'gaps' => $gaps,
            'daysWithoutMeasurement' => $daysWithoutMeasurement,
            'settingChangesPerDay' => $settingChangesPerDay,
            'stock' => $estimator->estimate(),
            'logfileDelay' => $boilerClock->logfileDelay(),
            'clockDrift' => null !== $controllerClockOffset && BoilerClock::isDrifted($controllerClockOffset) ? BoilerClock::describe($controllerClockOffset) : null,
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
