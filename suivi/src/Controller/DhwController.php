<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Day;
use App\Monitoring\LegionellaRise;
use App\Repository\DayRepository;
use App\Repository\MeasurementRepository;
use App\Touch\BoilerTimezone;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class DhwController extends AbstractController
{
    private const int DAYS = 30;
    private const int DAYS_BETWEEN_LEGIONELLA_RISES = 7;

    #[Route('/dhw', name: 'app_dhw', methods: ['GET'])]
    public function index(
        DayRepository $days,
        MeasurementRepository $measurements,
        BoilerTimezone $zone,
        #[Autowire(env: 'float:LEGIONELLA_TEMPERATURE')]
        float $legionellaTemperature,
    ): Response {
        $list = array_reverse($days->latest(self::DAYS));
        $legionella = array_first(array_filter($list, static fn (Day $day): bool => $day->reachedDhwTemperature($legionellaTemperature)));
        $riseDay = array_first(array_filter($list, static fn (Day $day): bool => ($day->getDhwTemperatureMax() ?? 0.0) >= LegionellaRise::detectionThreshold($legionellaTemperature)));
        $rise = null;
        if (null !== $riseDay) {
            $start = new \DateTimeImmutable($riseDay->getDate()->format('Y-m-d'), $zone);
            $rise = LegionellaRise::from($riseDay, $measurements->between($start, $start->modify('+1 day')), $zone, $legionellaTemperature);
        }

        return $this->render('dhw/index.html.twig', [
            'days' => $list,
            'legionella' => $legionella,
            'rise' => $rise,
            'legionellaTemperature' => $legionellaTemperature,
            'legionellaOverdue' => null !== $legionella && $list[0]->getDate()->diff($legionella->getDate())->days > self::DAYS_BETWEEN_LEGIONELLA_RISES,
        ]);
    }
}
