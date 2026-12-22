<?php

declare(strict_types=1);

namespace App\Controller;

use App\Monitoring\Charts;
use App\Monitoring\CurveComparison;
use App\Monitoring\CurveComparisons;
use App\Monitoring\HeatingCurve;
use App\Repository\DayRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\UX\Chartjs\Model\Chart;

final class CircuitsController extends AbstractController
{
    private const int DAYS = 30;

    #[Route('/circuits', name: 'app_circuits', methods: ['GET'])]
    public function index(
        DayRepository $days,
        CurveComparisons $curveComparisons,
        Charts $charts,
    ): Response {
        $comparisons = $curveComparisons->perCircuit();

        return $this->render('circuits/index.html.twig', [
            'days' => array_reverse($days->latest(self::DAYS)),
            'circuits' => $comparisons,
            'charts' => array_map(
                static fn (CurveComparison $circuit): ?Chart => !$circuit->curve instanceof HeatingCurve || null === $circuit->comparison ? null : $charts->heatingCurve($circuit->curve, $circuit->comparison['points']),
                $comparisons,
            ),
            'scatterDays' => CurveComparisons::SCATTER_DAYS,
        ]);
    }
}
