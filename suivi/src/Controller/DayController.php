<?php

declare(strict_types=1);

namespace App\Controller;

use App\Analysis\Phase;
use App\Monitoring\Charts;
use App\Monitoring\PhaseTimeline;
use App\Repository\CycleRepository;
use App\Repository\DayRepository;
use App\Repository\DhwChargeRepository;
use App\Repository\MeasurementRepository;
use App\Repository\SettingChangeRepository;
use App\Touch\BoilerTimezone;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class DayController extends AbstractController
{
    #[Route('/day/{date}', name: 'app_day', requirements: ['date' => '\d{4}-\d{2}-\d{2}'], methods: ['GET'])]
    public function show(
        string $date,
        DayRepository $days,
        MeasurementRepository $measurements,
        CycleRepository $cycles,
        DhwChargeRepository $charges,
        SettingChangeRepository $settingChanges,
        Charts $charts,
        BoilerTimezone $zone,
        #[Autowire(env: 'float:LEGIONELLA_TEMPERATURE')]
        float $legionellaTemperature,
    ): Response {
        $day = $days->find($date) ?? throw $this->createNotFoundException('Aucune mesure ce jour-là.');
        $start = new \DateTimeImmutable($date, $zone);
        $end = $start->modify('+1 day');
        $data = $measurements->between($start, $end);

        return $this->render('day/show.html.twig', [
            'day' => $day,
            'legionellaTemperature' => $legionellaTemperature,
            'previous' => $days->previous($day->getDate()),
            'next' => $days->next($day->getDate()),
            'cycles' => $cycles->startedBetween($start, $end),
            'charges' => $charges->startedBetween($start, $end),
            'settingChanges' => $settingChanges->between($start, $end),
            ...$charts->forDay($data, $zone),
            'timeline' => PhaseTimeline::segments($data, $start),
            'dayMinutes' => ($end->getTimestamp() - $start->getTimestamp()) / 60,
            'phases' => [Phase::Ignition, Phase::Combustion, Phase::Burnout, Phase::Suction, Phase::Alarm],
        ]);
    }
}
