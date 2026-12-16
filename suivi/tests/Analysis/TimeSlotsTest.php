<?php

declare(strict_types=1);

namespace App\Tests\Analysis;

use App\Analysis\Minute;
use App\Analysis\TimeSlots;
use PHPUnit\Framework\TestCase;

final class TimeSlotsTest extends TestCase
{
    public function testSlotsAreReadWhenTheSetpointExceedsItsDailyMinimumAndTheTankKeepsItsWholeSlot(): void
    {
        $paris = new \DateTimeZone('Europe/Paris');
        $measurements = [];
        $start = new \DateTimeImmutable('2026-11-15 00:00', $paris);
        for ($minute = 0; $minute < 1440; ++$minute) {
            $instant = $start->modify(\sprintf('+%d minutes', $minute));
            $time = (int) $instant->format('G') * 60 + (int) $instant->format('i');
            $measurements[] = new Minute(
                recordedAt: $instant->setTimezone(new \DateTimeZone('UTC')),
                status: 99,
                roomSetpoint1: $time >= 7 * 60 + 45 && $time < 22 * 60 ? 19.0 : ($time >= 22 * 60 ? 15.0 : 8.0),
                roomSetpoint2: 18.0,
                dhwSetpoint: $time >= 150 && $time < 390 ? ($time >= 300 ? 38.0 : 48.0) : 10.0,
            );
        }

        $slots = TimeSlots::forDay($measurements, $paris);

        self::assertSame([['start' => '07:45', 'end' => '22:00', 'setpoint' => 19.0], ['start' => '22:00', 'end' => '00:00', 'setpoint' => 15.0]], $slots['heating1']['slots']);
        self::assertSame([], $slots['heating2']['slots']);
        self::assertSame([['start' => '02:30', 'end' => '06:30', 'setpoint' => 48.0]], $slots['dhw']['slots']);
        self::assertSame('07:45–22:00 à 19 °C, 22:00–00:00 à 15 °C, sinon 8 °C', TimeSlots::describe($slots['heating1']));
        self::assertSame('constante à 18 °C', TimeSlots::describe($slots['heating2']));
    }
}
