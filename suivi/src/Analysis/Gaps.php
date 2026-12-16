<?php

declare(strict_types=1);

namespace App\Analysis;

final class Gaps
{
    public const int MINIMUM_MINUTES = 5;

    /**
     * @param list<?\DateTimeImmutable> $timestamps
     *
     * @return list<array{start: string, end: string, minutes: int}>
     */
    public static function forDay(array $timestamps, \DateTimeImmutable $start, \DateTimeImmutable $end, \DateTimeZone $timezone): array
    {
        $gaps = [];
        $previous = null;
        foreach ($timestamps as $instant) {
            if (null === $instant) {
                continue;
            }
            if (null !== $previous && $instant > $start && $previous < $end) {
                $minutes = intdiv($instant->getTimestamp() - $previous->getTimestamp(), 60) - 1;
                $from = max(self::minute($previous)->modify('+1 minute'), $start);
                $a = min(self::minute($instant), $end);
                $duration = intdiv($a->getTimestamp() - $from->getTimestamp(), 60);
                if ($minutes >= self::MINIMUM_MINUTES && $duration > 0) {
                    $gaps[] = [
                        'start' => $from->setTimezone($timezone)->format('H:i'),
                        'end' => $a->setTimezone($timezone)->format('H:i'),
                        'minutes' => $duration,
                    ];
                }
            }
            $previous = $instant;
        }

        return $gaps;
    }

    private static function minute(\DateTimeImmutable $instant): \DateTimeImmutable
    {
        return $instant->setTimestamp($instant->getTimestamp() - $instant->getTimestamp() % 60);
    }
}
