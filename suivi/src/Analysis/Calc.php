<?php

declare(strict_types=1);

namespace App\Analysis;

final class Calc
{
    private const int MINUTES_PER_DAY = 1440;

    /**
     * @param list<float> $values
     */
    public static function average(array $values): ?float
    {
        return [] === $values ? null : round(array_sum($values) / \count($values), 1);
    }

    public static function minutes(string $time): int
    {
        [$hours, $minutes] = array_map(intval(...), explode(':', $time));

        return 60 * $hours + $minutes;
    }

    public static function endMinutes(string $time): int
    {
        $minutes = self::minutes($time);

        return 0 === $minutes ? self::MINUTES_PER_DAY : $minutes;
    }
}
