<?php

declare(strict_types=1);

namespace App\Tests\Monitoring;

use App\Entity\Delivery;
use App\Entity\SiloCheck;
use App\Monitoring\PelletStock;
use App\Tests\TestFixtures;
use PHPUnit\Framework\TestCase;

final class PelletStockTest extends TestCase
{
    use TestFixtures;

    private const float GRAMS_PER_AUGER_SECOND = 2.0;
    private const int DELIVERY_LEAD_DAYS = 30;

    public function testWithoutKnownRemainderTheStockStaysUnknown(): void
    {
        self::assertNull(PelletStock::from([$this->delivery('2025-06-01', 5000, null)], [], [], new \DateTimeImmutable('2026-11-15'), 8.2, self::GRAMS_PER_AUGER_SECOND, self::DELIVERY_LEAD_DAYS));
    }

    public function testTheStockStartsFromTheLastCheckAndSubtractsTheBurnedAuger(): void
    {
        $days = [];
        foreach (range(10, 19) as $day) {
            $days[] = self::completeDay(\sprintf('2026-11-%02d', $day), 12, 1000.0, 5000.0, 200.0);
        }

        $stock = PelletStock::from(
            [$this->delivery('2025-06-01', 5000, 600), $this->delivery('2026-11-18', 1000, null)],
            [$this->siloCheck('2026-11-15', 2000)],
            $days,
            new \DateTimeImmutable('2026-11-20'),
            8.2,
            self::GRAMS_PER_AUGER_SECOND,
            self::DELIVERY_LEAD_DAYS,
        );

        self::assertNotNull($stock);
        self::assertTrue($stock->fromSiloCheck);
        self::assertSame(1000, $stock->deliveredSinceKg);
        self::assertSame(12.0, $stock->rateKgPerDay);
        self::assertSame(48.0, $stock->burnedKg);
        self::assertSame(0, $stock->daysWithoutMeasurement);
        self::assertEqualsWithDelta(2952.0, $stock->stockKg(), 0.01);
        self::assertEqualsWithDelta(2937.6, $stock->stockMinKg(), 0.1);
        self::assertSame('2027-07-22', $stock->emptyAround?->format('Y-m-d'));
        self::assertSame('2027-06-22', $stock->orderBefore?->format('Y-m-d'));
    }

    public function testTwoDeliveriesOnTheSameDayCountTogether(): void
    {
        $stock = PelletStock::from(
            [$this->delivery('2026-11-10', 3000, 200), $this->delivery('2026-11-10', 2500, null)],
            [],
            [],
            new \DateTimeImmutable('2026-11-10'),
            null,
            self::GRAMS_PER_AUGER_SECOND,
            self::DELIVERY_LEAD_DAYS,
        );

        self::assertNotNull($stock);
        self::assertSame(5700, $stock->referenceRemainingKg);
        self::assertSame(0, $stock->deliveredSinceKg);
    }

    public function testADayWithoutMeasurementCountsAtTheRateAndTooManyDaysMakeTheStockUnknown(): void
    {
        $days = array_map(static fn (int $day): mixed => self::completeDay(\sprintf('2026-11-%02d', $day), 12, 1000.0, 5000.0, 200.0), [10, 11, 12, 14]);

        $stock = PelletStock::from([], [$this->siloCheck('2026-11-11', 1000)], $days, new \DateTimeImmutable('2026-11-15'), null, self::GRAMS_PER_AUGER_SECOND, self::DELIVERY_LEAD_DAYS);
        self::assertNotNull($stock);
        self::assertSame(1, $stock->daysWithoutMeasurement);
        self::assertSame(36.0, $stock->burnedKg);

        self::assertNull(PelletStock::from([], [$this->siloCheck('2026-10-01', 1000)], $days, new \DateTimeImmutable('2026-11-15'), null, self::GRAMS_PER_AUGER_SECOND, self::DELIVERY_LEAD_DAYS));
    }

    public function testANonPositiveAugerRateIsRefusedRatherThanFreezingTheStock(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('PELLET_GRAMS_PER_AUGER_SECOND');

        PelletStock::from([], [$this->siloCheck('2026-11-11', 1000)], [], new \DateTimeImmutable('2026-11-15'), null, 0.0, self::DELIVERY_LEAD_DAYS);
    }

    private function delivery(string $date, int $mass, ?int $remaining): Delivery
    {
        return new Delivery(new \DateTimeImmutable($date), $mass, 31500)->setRemainingKg($remaining);
    }

    private function siloCheck(string $date, int $remaining): SiloCheck
    {
        return new SiloCheck(new \DateTimeImmutable($date), $remaining);
    }
}
