<?php

declare(strict_types=1);

namespace App\Tests\Analysis;

use App\Analysis\DayWindow;
use App\Analysis\Minute;
use PHPUnit\Framework\TestCase;

final class DayWindowTest extends TestCase
{
    private const int COMBUSTION = 4;
    private const int SUCTION = 7;
    private const int OFF = 99;

    public function testTheDayStopsBeforeTheNextMidnight(): void
    {
        $start = new \DateTimeImmutable('2026-11-04 00:00', new \DateTimeZone('UTC'));
        $end = $start->modify('+1 day');
        $window = new DayWindow($start, $end, [
            new Minute($start->modify('-1 minute'), self::OFF),
            new Minute($start, self::OFF),
            new Minute($end->modify('-1 minute'), self::OFF),
            new Minute($end, self::OFF),
        ]);

        self::assertEquals(
            [$start, $end->modify('-1 minute')],
            array_map(static fn (Minute $minute): \DateTimeImmutable => $minute->recordedAt, $window->measurementsOfTheDay()),
        );
        self::assertFalse($window->contains($end));
    }

    public function testTheBurnerStatusBeforeTheDayIgnoresSuction(): void
    {
        $start = new \DateTimeImmutable('2026-11-04 00:00', new \DateTimeZone('UTC'));
        $inTheDay = new Minute($start, self::OFF);

        $window = new DayWindow($start, $start->modify('+1 day'), [
            new Minute($start->modify('-2 minutes'), self::COMBUSTION),
            new Minute($start->modify('-1 minute'), self::SUCTION),
            $inTheDay,
        ]);
        self::assertSame(self::COMBUSTION, $window->burnerStatusBeforeTheDay());

        self::assertNull(new DayWindow($start, $start->modify('+1 day'), [$inTheDay])->burnerStatusBeforeTheDay());
    }
}
