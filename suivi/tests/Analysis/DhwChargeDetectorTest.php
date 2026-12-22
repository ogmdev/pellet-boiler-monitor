<?php

declare(strict_types=1);

namespace App\Tests\Analysis;

use App\Analysis\DhwChargeDetector;
use App\Analysis\DhwChargeRelation;
use App\Analysis\Minute;
use App\Analysis\Phase;
use PHPUnit\Framework\TestCase;

final class DhwChargeDetectorTest extends TestCase
{
    public function testAChargeDuringACycleCausesNoStart(): void
    {
        $charges = new DhwChargeDetector()->detect($this->measurements([4, 4, 4, 4, 5, 99], [0, 1, 1, 1, 0, 0]));

        self::assertCount(1, $charges);
        self::assertSame(3, $charges[0]->getMinutes());
        self::assertSame(Phase::Combustion, $charges[0]->getStartPhase());
        self::assertSame(0, $charges[0]->getStarts());
        self::assertSame(DhwChargeRelation::DuringCycle, $charges[0]->getRelation());
    }

    public function testAStartDuringTheChargeIsAttributedToIt(): void
    {
        $charges = new DhwChargeDetector()->detect($this->measurements([99, 99, 99, 2, 2, 3, 4, 4], [0, 1, 1, 1, 1, 1, 1, 0]));

        self::assertSame(Phase::Off, $charges[0]->getStartPhase());
        self::assertSame(1, $charges[0]->getStarts());
        self::assertSame(DhwChargeRelation::StartCaused, $charges[0]->getRelation());
    }

    public function testAStartDuringTheDemandBeforeThePumpIsAttributedToIt(): void
    {
        $measurements = $this->measurements([99, 99, 2, 2, 3, 4, 4, 4], [0, 0, 0, 0, 0, 0, 1, 0], [1, 2, 3, 4, 5, 6, 7]);

        $charge = new DhwChargeDetector()->detect($measurements)[0];

        self::assertSame('2026-11-03 00:01', $charge->getDemandedAt()->format('Y-m-d H:i'));
        self::assertSame('2026-11-03 00:06', $charge->getStartedAt()->format('Y-m-d H:i'));
        self::assertSame(Phase::Off, $charge->getStartPhase());
        self::assertSame(1, $charge->getStarts());
        self::assertSame(DhwChargeRelation::StartCaused, $charge->getRelation());
    }

    public function testABurnerAlreadyRunningBeforeTheDemandCountsNoStart(): void
    {
        $measurements = $this->measurements([99, 2, 2, 3, 4, 4], [0, 0, 0, 0, 1, 0], [2, 3, 4, 5]);

        $charge = new DhwChargeDetector()->detect($measurements)[0];

        self::assertSame(Phase::Ignition, $charge->getStartPhase());
        self::assertSame(0, $charge->getStarts());
        self::assertSame(DhwChargeRelation::DuringCycle, $charge->getRelation());
    }

    public function testTheDemandGoesBackAtMostThirtyMinutesBeforeThePump(): void
    {
        $statuses = [99, 2, 2, 3, ...array_fill(0, 40, 4), 4];
        $pumps = [...array_fill(0, 44, 0), 1];
        $measurements = $this->measurements($statuses, $pumps, array_keys($statuses));

        $charge = new DhwChargeDetector()->detect($measurements)[0];

        self::assertSame('2026-11-03 00:14', $charge->getDemandedAt()->format('Y-m-d H:i'));
        self::assertSame(0, $charge->getStarts());
    }

    public function testAStatusZeroBeforeIgnitionCountsASingleStart(): void
    {
        $charges = new DhwChargeDetector()->detect($this->measurements([99, 0, 1, 2, 3, 4, 99], [0, 1, 1, 1, 1, 1, 0]));

        self::assertSame(1, $charges[0]->getStarts());
    }

    public function testATankPumpPauseBelowItsSetpointDoesNotEndTheCharge(): void
    {
        $measurements = $this->measurements([4, 4, 4, 99, 2, 2, 4, 4, 4], [0, 1, 1, 0, 0, 0, 1, 1, 0], [0, 1, 2, 3, 4, 5, 6, 7]);

        $charges = new DhwChargeDetector()->detect($measurements);

        self::assertCount(1, $charges);
        self::assertSame('2026-11-03 00:01', $charges[0]->getStartedAt()->format('Y-m-d H:i'));
        self::assertSame('2026-11-03 00:07', $charges[0]->getEndedAt()->format('Y-m-d H:i'));
        self::assertSame(4, $charges[0]->getMinutes());
        self::assertSame(1, $charges[0]->getStarts());
    }

    public function testAPauseThatEndsTheDemandEndsTheChargeWithoutItsStarts(): void
    {
        $measurements = $this->measurements([4, 4, 4, 99, 2, 2, 4], [0, 1, 1, 0, 0, 0, 0], [0, 1, 2, 3, 4]);

        $charges = new DhwChargeDetector()->detect($measurements);

        self::assertCount(1, $charges);
        self::assertSame('2026-11-03 00:02', $charges[0]->getEndedAt()->format('Y-m-d H:i'));
        self::assertSame(0, $charges[0]->getStarts());
    }

    public function testAGapInTheMeasurementsEndsTheCharge(): void
    {
        $measurements = [...$this->measurements([99, 99, 99], [0, 1, 1]), ...$this->measurements([99, 99, 99], [1, 1, 0], start: '2026-11-03 01:33')];

        $charges = new DhwChargeDetector()->detect($measurements);

        self::assertCount(1, $charges);
        self::assertSame('2026-11-03 00:02', $charges[0]->getEndedAt()->format('Y-m-d H:i'));
        self::assertSame(2, $charges[0]->getMinutes());
    }

    public function testASuctionAtTheStartTakesThePrecedingPhase(): void
    {
        $charges = new DhwChargeDetector()->detect($this->measurements([4, 7, 7, 4], [0, 1, 1, 0]));

        self::assertSame(Phase::Combustion, $charges[0]->getStartPhase());
        self::assertSame(0, $charges[0]->getStarts());
    }

    public function testAChargeWithoutBurnerOrStart(): void
    {
        $charges = new DhwChargeDetector()->detect($this->measurements([99, 99, 99], [0, 1, 0]));

        self::assertSame(DhwChargeRelation::WithoutBurner, $charges[0]->getRelation());
    }

    public function testAChargeAlreadyRunningAtTheStartIsIgnoredAndOneRunningAtTheEndIsKept(): void
    {
        $charges = new DhwChargeDetector()->detect($this->measurements([99, 99, 99, 99, 99], [1, 1, 0, 1, 1]));

        self::assertCount(1, $charges);
        self::assertSame('2026-11-03 00:03', $charges[0]->getStartedAt()->format('Y-m-d H:i'));
        self::assertSame('2026-11-03 00:04', $charges[0]->getEndedAt()->format('Y-m-d H:i'));
        self::assertSame(2, $charges[0]->getMinutes());
    }

    public function testTankAndBoilerTemperatures(): void
    {
        $measurements = $this->measurements([99, 99, 99, 99, 99], [0, 1, 1, 1, 0], boilerAndTank: [[70.0, 44.0], [70.5, 44.1], [62.0, 47.0], [64.0, 49.5], [66.0, 49.4]]);

        $charge = new DhwChargeDetector()->detect($measurements)[0];

        self::assertSame(44.1, $charge->getDhwTemperatureStart());
        self::assertSame(49.5, $charge->getDhwTemperatureEnd());
        self::assertSame(70.5, $charge->getBoilerTemperatureStart());
        self::assertSame(62.0, $charge->getBoilerTemperatureMin());
    }

    /**
     * @param list<int>                 $statuses
     * @param list<0|1>                 $pumps
     * @param list<int>                 $demandMinutes
     * @param list<array{float, float}> $boilerAndTank
     *
     * @return list<Minute>
     */
    private function measurements(array $statuses, array $pumps, array $demandMinutes = [], array $boilerAndTank = [], string $start = '2026-11-03 00:00'): array
    {
        $instant = new \DateTimeImmutable($start, new \DateTimeZone('UTC'));

        return array_map(static fn (int $status, int $pump, int $minute): Minute => new Minute(
            recordedAt: $instant->modify(\sprintf('+%d minutes', $minute)),
            status: $status,
            boilerTemperature: $boilerAndTank[$minute][0] ?? 70.0,
            dhw: $boilerAndTank[$minute][1] ?? 50.0,
            dhwSetpoint: \in_array($minute, $demandMinutes, true) ? 55.0 : 15.0,
            dhwPump: 1 === $pump,
        ), $statuses, $pumps, array_keys($statuses));
    }
}
