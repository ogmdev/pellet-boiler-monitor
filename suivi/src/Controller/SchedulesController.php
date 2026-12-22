<?php

declare(strict_types=1);

namespace App\Controller;

use App\Analysis\TimeSlots;
use App\Entity\Day;
use App\Monitoring\ScheduleChanges;
use App\Repository\DayRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class SchedulesController extends AbstractController
{
    private const int DAYS = 14;
    private const int DAYS_PER_WEEK = 7;

    #[Route('/schedules', name: 'app_schedules', methods: ['GET'])]
    public function index(DayRepository $repository, ScheduleChanges $scheduleChanges): Response
    {
        $days = $repository->latest(self::DAYS + self::DAYS_PER_WEEK);
        $byDate = Day::indexedByDate($days);

        $rows = [];
        foreach (\array_slice(array_reverse($days), 0, self::DAYS) as $day) {
            $previousWeek = $byDate[$day->getDate()->modify(\sprintf('-%d days', self::DAYS_PER_WEEK))->format('Y-m-d')] ?? null;
            $series = [];
            foreach (TimeSlots::SERIES as $key) {
                $series[$key] = [
                    'schedule' => $day->slot($key),
                    'changed' => $scheduleChanges->changed($day, $previousWeek, $key),
                ];
            }
            $rows[] = ['day' => $day, 'series' => $series];
        }

        return $this->render('schedules/index.html.twig', ['rows' => $rows]);
    }
}
