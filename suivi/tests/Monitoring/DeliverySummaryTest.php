<?php

declare(strict_types=1);

namespace App\Tests\Monitoring;

use App\Entity\Delivery;
use App\Monitoring\ConsumptionPeriod;
use App\Monitoring\DeliverySummary;
use PHPUnit\Framework\TestCase;

final class DeliverySummaryTest extends TestCase
{
    public function testTheCostIncludesFeesAndTheMassInKilograms(): void
    {
        self::assertSame(128000, $this->delivery('2020-01-01', 5000, 25000, 3000, 0)->getCostCents());
        self::assertSame(4785, $this->delivery('2020-01-01', 150, 31900, 0, 0)->getCostCents());
    }

    public function testAPeriodGoesFromOneKnownRemainderToTheNextThroughDeliveriesWithoutRemainder(): void
    {
        $summary = DeliverySummary::from([
            $this->delivery('2020-01-01', 5000, 25000, 3000, 200),
            $this->delivery('2021-01-01', 3000, 30000, 3000, null),
            $this->delivery('2022-01-01', 4000, 35000, 3000, 500),
        ]);

        self::assertSame(12000, $summary->deliveredKg);
        self::assertSame(364000, $summary->spendingCents);
        self::assertCount(1, $summary->periods);
        $period = $summary->periods[0];
        self::assertSame('2020-01-01', $period->start->format('Y-m-d'));
        self::assertSame('2022-01-01', $period->end->format('Y-m-d'));
        self::assertSame(7700, $period->consumptionKg);
        self::assertSame(221000, $period->spendingCents);
        self::assertTrue($period->exact);
        self::assertNull($summary->overall);
        self::assertSame($period, $summary->reference());
    }

    public function testAfterTheLastKnownRemainderConsumptionIsAMaximumWithoutTheLastDelivery(): void
    {
        $summary = DeliverySummary::from([
            $this->delivery('2020-01-01', 5000, 25000, 3000, 0),
            $this->delivery('2022-01-01', 200, 30000, 0, 0),
            $this->delivery('2023-01-01', 3000, 30000, 3000, null),
            $this->delivery('2024-01-01', 4000, 35000, 3000, null),
        ]);

        [$first, $last] = $summary->periods;
        self::assertSame(5000, $first->consumptionKg);
        self::assertTrue($first->exact);
        self::assertSame('2024-01-01', $last->end->format('Y-m-d'));
        self::assertSame(3200, $last->consumptionKg);
        self::assertSame(99000, $last->spendingCents);
        self::assertFalse($last->exact);

        $overall = $summary->overall;
        self::assertInstanceOf(ConsumptionPeriod::class, $overall);
        self::assertSame('2020-01-01', $overall->start->format('Y-m-d'));
        self::assertSame(8200, $overall->consumptionKg);
        self::assertSame(227000, $overall->spendingCents);
        self::assertFalse($overall->exact);
        self::assertSame($overall, $summary->reference());
    }

    public function testRatesRelateToThePeriodDays(): void
    {
        $period = new ConsumptionPeriod(new \DateTimeImmutable('2021-01-01'), new \DateTimeImmutable('2022-01-01'), 3650, 73000, true);

        self::assertSame(365, $period->days());
        self::assertEqualsWithDelta(10.0, $period->kgPerDay(), 0.0001);
        self::assertEqualsWithDelta(3652.5, $period->kgPerYear(), 0.0001);
        self::assertEqualsWithDelta(73050.0, $period->spendingCentsPerYear(), 0.0001);
    }

    public function testWithoutKnownRemainderNoPeriodIsComputed(): void
    {
        $summary = DeliverySummary::from([
            $this->delivery('2020-01-01', 5000, 25000, 3000, null),
            $this->delivery('2021-01-01', 3000, 30000, 3000, null),
        ]);

        self::assertSame([], $summary->periods);
        self::assertNull($summary->reference());
    }

    public function testASingleDeliveryGivesNoPeriod(): void
    {
        self::assertSame([], DeliverySummary::from([$this->delivery('2020-01-01', 5000, 25000, 3000, 0)])->periods);
        self::assertSame([], DeliverySummary::from([])->periods);
    }

    public function testTwoDeliveriesOnTheSameDayGiveNoEmptyPeriod(): void
    {
        $summary = DeliverySummary::from([
            $this->delivery('2020-01-01', 100, 25000, 0, 0),
            $this->delivery('2020-01-01', 5000, 25000, 3000, 100),
        ]);

        self::assertSame([], $summary->periods);
    }

    public function testSameDayDeliveriesCountAsOneWhateverTheEntryOrder(): void
    {
        $large = $this->delivery('2020-01-01', 5000, 25000, 0, 100);
        $small = $this->delivery('2020-01-01', 100, 25000, 0, 0);
        $next = $this->delivery('2021-01-01', 3000, 30000, 0, 200);

        foreach ([[$large, $small, $next], [$small, $large, $next]] as $deliveries) {
            $summary = DeliverySummary::from($deliveries);

            self::assertCount(1, $summary->periods);
            self::assertSame('2020-01-01', $summary->periods[0]->start->format('Y-m-d'));
            self::assertSame(4900, $summary->periods[0]->consumptionKg);
            self::assertSame(127500, $summary->periods[0]->spendingCents);
            self::assertTrue($summary->periods[0]->exact);
        }
    }

    public function testTheMaximumCountsNoDeliveryOfTheLastDay(): void
    {
        $summary = DeliverySummary::from([
            $this->delivery('2020-01-01', 5000, 25000, 0, 0),
            $this->delivery('2021-01-01', 3000, 30000, 0, null),
            $this->delivery('2021-01-01', 200, 30000, 0, null),
        ]);

        self::assertCount(1, $summary->periods);
        self::assertSame(5000, $summary->periods[0]->consumptionKg);
        self::assertSame(125000, $summary->periods[0]->spendingCents);
        self::assertFalse($summary->periods[0]->exact);
    }

    public function testAnOverestimatedRemainderMakesThePeriodInconsistentWithoutBeingTheReference(): void
    {
        $summary = DeliverySummary::from([
            $this->delivery('2020-01-01', 1000, 25000, 0, 0),
            $this->delivery('2021-01-01', 3000, 30000, 0, 1500),
        ]);

        self::assertSame(-500, $summary->periods[0]->consumptionKg);
        self::assertTrue($summary->periods[0]->inconsistent());
        self::assertNull($summary->reference());
    }

    private function delivery(string $date, int $massKg, int $pricePerTonneCents, int $feeCents, ?int $remainingKg): Delivery
    {
        return new Delivery(new \DateTimeImmutable($date), $massKg, $pricePerTonneCents)
            ->setFeeCents($feeCents)
            ->setRemainingKg($remainingKg);
    }
}
