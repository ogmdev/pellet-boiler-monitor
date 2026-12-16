<?php

declare(strict_types=1);

namespace App\Tests\Analysis;

use App\Analysis\Circuits;
use App\Analysis\FlowLimits;
use App\Analysis\Minute;
use App\Entity\Reading;
use PHPUnit\Framework\TestCase;

final class CircuitsTest extends TestCase
{
    public function testControlIsMeasuredOverPumpMinutes(): void
    {
        $summary = Circuits::summary($this->measurements([
            [true, 30.0, 29.0],
            [true, 31.0, 29.0],
            [true, 29.5, 29.0],
            [false, 50.0, 29.0],
        ]), FlowLimits::none());

        self::assertSame(3, $summary[1]['pumpMinutes']);
        self::assertSame(29.0, $summary[1]['averageSetpoint']);
        self::assertSame(30.2, $summary[1]['averageFlow']);
        self::assertSame(1.2, $summary[1]['averageDeviation']);
        self::assertSame(0.667, $summary[1]['onTargetShare']);
        self::assertNull($summary[1]['minutesAtMinimum']);
        self::assertSame(0, $summary[1]['boundedMinutes']);
        self::assertSame(0, $summary[2]['pumpMinutes']);
        self::assertNull($summary[2]['averageDeviation']);
    }

    public function testASetpointStuckAtTheMinimumIsJudgedWithTheSettingOfTheTime(): void
    {
        $limits = FlowLimits::from([
            $this->reading('2026-11-14 18:07', 25.0, 70.0),
            $this->reading('2026-11-14 10:07', 25.0, 70.0),
            $this->reading('2026-11-14 19:07', 23.0, 40.0),
        ]);
        $measurements = $this->measurements([[true, 25.0, 25.0], [true, 26.0, 26.0], [true, 23.1, 23.0], [true, 24.0, 24.0]], '2026-11-14 19:01');

        $summary = Circuits::summary($measurements, $limits);

        self::assertSame(2, $summary[1]['minutesAtMinimum']);
        self::assertSame(4, $summary[1]['boundedMinutes']);
        self::assertSame(0, $summary[1]['minutesAtMaximum']);
        self::assertNull(FlowLimits::from([$this->reading('2026-11-14 10:07', 25.0, 70.0)])->at(1, new \DateTimeImmutable('2026-11-14 09:00', new \DateTimeZone('UTC'))));
    }

    /**
     * @param list<array{bool, float, float}> $minutes
     *
     * @return list<Minute>
     */
    private function measurements(array $minutes, string $start = '2026-11-14 12:00'): array
    {
        $instant = new \DateTimeImmutable($start, new \DateTimeZone('UTC'));

        return array_map(static fn (array $minute, int $rank): Minute => new Minute(
            recordedAt: $instant->modify(\sprintf('+%d minutes', 3 * $rank)),
            status: 99,
            flow1: $minute[1],
            flowSetpoint1: $minute[2],
            pump1: $minute[0],
        ), $minutes, array_keys($minutes));
    }

    private function reading(string $recordedAt, float $minimum, float $maximum): Reading
    {
        return new Reading(new \DateTimeImmutable($recordedAt, new \DateTimeZone('UTC')), [
            'CAPPL:LOCAL.hk[0].vorlauftemp_min' => ['label' => 'Départ minimum', 'value' => $minimum, 'display' => ''],
            'CAPPL:LOCAL.hk[0].vorlauftemp_max' => ['label' => 'Départ maximum', 'value' => $maximum, 'display' => ''],
        ]);
    }
}
