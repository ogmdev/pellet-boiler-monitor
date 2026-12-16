<?php

declare(strict_types=1);

namespace App\Controller;

use App\Acquisition\LiveReading;
use App\Entity\Reading;
use App\Monitoring\BoilerClock;
use App\Repository\ReadingRepository;
use App\Touch\TouchVariables;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class LiveController extends AbstractController
{
    #[Route('/live', name: 'app_live', methods: ['GET'])]
    public function index(LiveReading $liveReading, ReadingRepository $readings, BoilerClock $boilerClock): Response
    {
        $live = $liveReading->reading();
        $reading = $live ?? $readings->latest();
        $controllerClockOffset = $reading instanceof Reading ? $boilerClock->controllerClockOffset($reading) : null;
        $time = $reading?->value(TouchVariables::CLOCK);

        return $this->render('live/index.html.twig', [
            'reading' => $reading,
            'live' => $live instanceof Reading,
            'controllerTime' => \is_float($time) ? new \DateTimeImmutable('@'.(int) $time) : null,
            'clockDrift' => null !== $controllerClockOffset && BoilerClock::isDrifted($controllerClockOffset) ? BoilerClock::describe($controllerClockOffset) : null,
            'counters' => TouchVariables::READING,
            'faults' => TouchVariables::FAULTS,
            'cacheSeconds' => LiveReading::CACHE_SECONDS,
            'interval' => LiveReading::REFRESH_SECONDS,
        ]);
    }
}
