<?php

declare(strict_types=1);

namespace App\Monitoring;

use App\Analysis\DailySchedule;
use App\Analysis\Slot;
use App\Analysis\TimeSlots;
use App\Entity\Day;

final readonly class ScheduleChanges
{
    public const int TOLERANCE_MINUTES = 10;

    public function changed(Day $day, ?Day $previousWeek, string $key): bool
    {
        if (!$previousWeek instanceof Day || !$day->isComplete() || !$previousWeek->isComplete()) {
            return false;
        }
        $before = $previousWeek->slot($key);
        $after = $day->slot($key);

        if (!$before instanceof DailySchedule || !$after instanceof DailySchedule) {
            return false;
        }
        if (\in_array($key, TimeSlots::STEPPED_SERIES, true) && [] !== $before->slots && [] !== $after->slots
            && abs($this->highestSetpoint($before->slots) - $this->highestSetpoint($after->slots)) > TimeSlots::THRESHOLD) {
            return false;
        }

        return !$this->similar($key, $before->slots, $after->slots, $this->dhwSlots($key, $previousWeek), $this->dhwSlots($key, $day));
    }

    /**
     * @return list<Slot>
     */
    private function dhwSlots(string $key, Day $day): array
    {
        return \in_array($key, TimeSlots::STEPPED_SERIES, true) ? $day->slot('dhw')->slots ?? [] : [];
    }

    /**
     * @param list<Slot> $dhwSlots
     */
    private function during(int $minute, array $dhwSlots): bool
    {
        return array_any($dhwSlots, static fn (Slot $slot): bool => $minute >= $slot->startMinute() && $minute <= $slot->endMinute());
    }

    /**
     * @param list<Slot> $before
     * @param list<Slot> $after
     * @param list<Slot> $dhwBefore
     * @param list<Slot> $dhwAfter
     */
    private function similar(string $key, array $before, array $after, array $dhwBefore, array $dhwAfter): bool
    {
        $before = $this->markers($key, $before);
        $after = $this->markers($key, $after);
        if ([] === $before || [] === $after) {
            return true;
        }
        if (\count($before) !== \count($after)) {
            return false;
        }
        foreach ($before as $rank => $slot) {
            $other = $after[$rank];
            $comparableStarts = !$this->during($slot->startMinute(), $dhwBefore) || !$this->during($other->startMinute(), $dhwAfter);
            if (($comparableStarts && abs($slot->startMinute() - $other->startMinute()) > self::TOLERANCE_MINUTES)
                || abs($slot->endMinute() - $other->endMinute()) > self::TOLERANCE_MINUTES) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param list<Slot> $slots
     *
     * @return list<Slot>
     */
    private function markers(string $key, array $slots): array
    {
        if ([] === $slots || !\in_array($key, TimeSlots::STEPPED_SERIES, true)) {
            return $slots;
        }
        $comfort = $this->highestSetpoint($slots);

        return array_values(array_filter($slots, static fn (Slot $slot): bool => $slot->setpoint >= $comfort - TimeSlots::THRESHOLD));
    }

    /**
     * @param non-empty-list<Slot> $slots
     */
    private function highestSetpoint(array $slots): float
    {
        return max(array_map(static fn (Slot $slot): float => $slot->setpoint, $slots));
    }
}
