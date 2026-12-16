<?php

declare(strict_types=1);

namespace App\Controller;

use App\Analysis\Calc;
use App\Analysis\TimeSlots;
use App\Entity\Day;
use App\Repository\DayRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class SchedulesController extends AbstractController
{
    private const int DAYS = 14;
    private const int DAYS_PER_WEEK = 7;
    public const int TOLERANCE_MINUTES = 10;

    #[Route('/schedules', name: 'app_schedules', methods: ['GET'])]
    public function index(DayRepository $repository): Response
    {
        $days = $repository->latest(self::DAYS + self::DAYS_PER_WEEK);
        $byDate = [];
        foreach ($days as $day) {
            $byDate[$day->getDate()->format('Y-m-d')] = $day;
        }

        $rows = [];
        foreach (\array_slice(array_reverse($days), 0, self::DAYS) as $day) {
            $previousWeek = $byDate[$day->getDate()->modify(\sprintf('-%d days', self::DAYS_PER_WEEK))->format('Y-m-d')] ?? null;
            $series = [];
            foreach (TimeSlots::SERIES as $key) {
                $schedule = $day->slot($key);
                $series[$key] = [
                    'text' => null === $schedule ? null : TimeSlots::describe($schedule),
                    'changed' => $this->changed($day, $previousWeek, $key),
                ];
            }
            $rows[] = ['day' => $day, 'series' => $series];
        }

        return $this->render('schedules/index.html.twig', ['rows' => $rows]);
    }

    private function changed(Day $day, ?Day $previousWeek, string $key): bool
    {
        if (!$previousWeek instanceof Day || !$day->isComplete() || !$previousWeek->isComplete()) {
            return false;
        }
        $before = $previousWeek->slot($key);
        $after = $day->slot($key);

        if (null === $before || null === $after) {
            return false;
        }
        if (\in_array($key, TimeSlots::STEPPED_SERIES, true) && [] !== $before['slots'] && [] !== $after['slots']
            && abs(max(array_column($before['slots'], 'setpoint')) - max(array_column($after['slots'], 'setpoint'))) > TimeSlots::THRESHOLD) {
            return false;
        }

        return !$this->similar($key, $before, $after, $this->dhwSlots($key, $previousWeek), $this->dhwSlots($key, $day));
    }

    /**
     * @return list<array{start: string, end: string, setpoint: float}>
     */
    private function dhwSlots(string $key, Day $day): array
    {
        return \in_array($key, TimeSlots::STEPPED_SERIES, true) ? $day->slot('dhw')['slots'] ?? [] : [];
    }

    /**
     * @param list<array{start: string, end: string, setpoint: float}> $dhwSlots
     */
    private function during(string $time, array $dhwSlots): bool
    {
        $minute = Calc::minutes($time);

        return array_any($dhwSlots, static fn (array $slot): bool => $minute >= Calc::minutes($slot['start']) && $minute <= Calc::endMinutes($slot['end']));
    }

    /**
     * @param array{low: float, slots: list<array{start: string, end: string, setpoint: float}>} $before
     * @param array{low: float, slots: list<array{start: string, end: string, setpoint: float}>} $after
     * @param list<array{start: string, end: string, setpoint: float}>                           $dhwBefore
     * @param list<array{start: string, end: string, setpoint: float}>                           $dhwAfter
     */
    private function similar(string $key, array $before, array $after, array $dhwBefore, array $dhwAfter): bool
    {
        $before = $this->markers($key, $before['slots']);
        $after = $this->markers($key, $after['slots']);
        if (null === $before || null === $after) {
            return true;
        }
        if (\count($before) !== \count($after)) {
            return false;
        }
        foreach ($before as $rank => $slot) {
            $other = $after[$rank];
            $comparableStarts = !$this->during($slot['start'], $dhwBefore) || !$this->during($other['start'], $dhwAfter);
            if (($comparableStarts && abs(Calc::minutes($slot['start']) - Calc::minutes($other['start'])) > self::TOLERANCE_MINUTES)
                || abs(Calc::endMinutes($slot['end']) - Calc::endMinutes($other['end'])) > self::TOLERANCE_MINUTES) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param list<array{start: string, end: string, setpoint: float}> $slots
     *
     * @return list<array{start: string, end: string, setpoint: float}>|null
     */
    private function markers(string $key, array $slots): ?array
    {
        if ([] === $slots) {
            return null;
        }
        if (!\in_array($key, TimeSlots::STEPPED_SERIES, true)) {
            return $slots;
        }
        $comfort = max(array_column($slots, 'setpoint'));

        return array_values(array_filter($slots, static fn (array $slot): bool => $slot['setpoint'] >= $comfort - TimeSlots::THRESHOLD));
    }
}
