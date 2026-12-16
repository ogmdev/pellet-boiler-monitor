<?php

declare(strict_types=1);

namespace App\Tests\Analysis;

use App\Analysis\CycleDetector;
use App\Analysis\Minute;
use PHPUnit\Framework\TestCase;

final class CycleDetectorTest extends TestCase
{
    public function testSplitsACycleIntoPhases(): void
    {
        $cycles = new CycleDetector()->detect($this->measurements([99, 99, 2, 2, 3, 4, 4, 4, 5, 5, 99]));

        self::assertCount(1, $cycles);
        self::assertSame('2026-10-26 00:02', $cycles[0]->getStartedAt()->format('Y-m-d H:i'));
        self::assertSame('2026-10-26 00:09', $cycles[0]->getEndedAt()->format('Y-m-d H:i'));
        self::assertSame(3, $cycles[0]->getIgnitionMinutes());
        self::assertSame(3, $cycles[0]->getCombustionMinutes());
        self::assertSame(2, $cycles[0]->getBurnoutMinutes());
        self::assertSame(70.2, $cycles[0]->getBoilerTemperatureStart());
        self::assertSame(330.0, $cycles[0]->getFlameTemperatureMax());
    }

    public function testIgnoresACycleAlreadyStartedAtTheBeginningOfTheMeasurements(): void
    {
        $cycles = new CycleDetector()->detect($this->measurements([4, 4, 5, 99, 2, 4, 5, 99]));

        self::assertCount(1, $cycles);
        self::assertSame('2026-10-26 00:04', $cycles[0]->getStartedAt()->format('Y-m-d H:i'));
    }

    public function testASuctionInTheMiddleOfACycleDoesNotSplitIt(): void
    {
        $cycles = new CycleDetector()->detect($this->measurements([99, 2, 3, 7, 7, 4, 4, 5, 7, 99, 7, 99]));

        self::assertCount(1, $cycles);
        self::assertSame('2026-10-26 00:01', $cycles[0]->getStartedAt()->format('Y-m-d H:i'));
        self::assertSame('2026-10-26 00:07', $cycles[0]->getEndedAt()->format('Y-m-d H:i'));
        self::assertSame(2, $cycles[0]->getIgnitionMinutes());
        self::assertSame(2, $cycles[0]->getCombustionMinutes());
        self::assertSame(1, $cycles[0]->getBurnoutMinutes());
    }

    public function testARelightAfterASuctionOpensANewCycle(): void
    {
        $cycles = new CycleDetector()->detect($this->measurements([99, 2, 3, 4, 5, 7, 2, 3, 4, 5, 99]));

        self::assertCount(2, $cycles);
        self::assertSame('2026-10-26 00:04', $cycles[0]->getEndedAt()->format('Y-m-d H:i'));
        self::assertSame('2026-10-26 00:06', $cycles[1]->getStartedAt()->format('Y-m-d H:i'));
        self::assertSame(2, $cycles[1]->getIgnitionMinutes());
    }

    public function testASuctionDuringIgnitionKeepsTheSameCycle(): void
    {
        $cycles = new CycleDetector()->detect($this->measurements([99, 2, 7, 2, 3, 4, 5, 99]));

        self::assertCount(1, $cycles);
        self::assertSame(3, $cycles[0]->getIgnitionMinutes());
    }

    public function testKeepsACycleStillRunningAtTheEndOfTheMeasurements(): void
    {
        $cycles = new CycleDetector()->detect($this->measurements([99, 2, 4, 4]));

        self::assertCount(1, $cycles);
        self::assertSame(2, $cycles[0]->getCombustionMinutes());
    }

    public function testACycleCountsItsIgnitionsAndItsCombustionDraught(): void
    {
        $measurements = $this->measurements([99, 2, 3, 2, 3, 4, 4, 5, 99, 4, 5, 99], [5 => [100.0, 70.0], 6 => [106.0, 70.0], 7 => [50.0, 70.0], 9 => [90.0, 70.0]]);

        $cycles = new CycleDetector()->detect($measurements);

        self::assertCount(2, $cycles);
        self::assertSame(2, $cycles[0]->getStarts());
        self::assertSame(103.0, $cycles[0]->getCombustionDraught());
        self::assertSame(70.0, $cycles[0]->getCombustionDraughtSetpoint());
        self::assertSame(0, $cycles[1]->getStarts());
        self::assertSame(90.0, $cycles[1]->getCombustionDraught());
    }

    /**
     * @param list<int>                       $statuses
     * @param array<int, array{float, float}> $draughtsAndSetpoints
     *
     * @return list<Minute>
     */
    private function measurements(array $statuses, array $draughtsAndSetpoints = []): array
    {
        $start = new \DateTimeImmutable('2026-10-26 00:00', new \DateTimeZone('UTC'));

        return array_map(static fn (int $status, int $minute): Minute => new Minute(
            recordedAt: $start->modify(\sprintf('+%d minutes', $minute)),
            status: $status,
            boilerTemperature: 70.0 + $minute / 10,
            flameTemperature: 4 === $status ? 300.0 + 10 * ($minute - 4) : 100.0,
            draught: $draughtsAndSetpoints[$minute][0] ?? null,
            draughtSetpoint: $draughtsAndSetpoints[$minute][1] ?? null,
        ), $statuses, array_keys($statuses));
    }
}
