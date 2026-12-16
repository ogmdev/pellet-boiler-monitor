<?php

declare(strict_types=1);

namespace App\Monitoring;

use App\Entity\Day;
use App\Entity\Delivery;
use App\Entity\SiloCheck;

final readonly class PelletStock
{
    public const float UNCERTAINTY = 0.3;
    public const int RATE_DAYS = 14;
    public const int MINIMUM_RATE_DAYS = 3;
    public const int MAX_DAYS_WITHOUT_MEASUREMENT = 7;
    public const int DELIVERY_LEAD_DAYS = 21;

    private function __construct(
        public float $gramsPerAugerSecond,
        public \DateTimeImmutable $reference,
        public bool $fromSiloCheck,
        public int $referenceRemainingKg,
        public int $deliveredSinceKg,
        public float $burnedKg,
        public int $daysWithoutMeasurement,
        public ?float $rateKgPerDay,
        public ?float $annualRateKgPerDay,
        public ?\DateTimeImmutable $emptyAround,
        public ?\DateTimeImmutable $orderBefore,
    ) {
    }

    /**
     * @param list<Delivery>  $deliveries
     * @param list<SiloCheck> $siloChecks
     * @param list<Day>       $days
     */
    public static function from(array $deliveries, array $siloChecks, array $days, \DateTimeImmutable $today, ?float $annualRateKgPerDay, float $gramsPerAugerSecond): ?self
    {
        if ($gramsPerAugerSecond <= 0.0) {
            throw new \InvalidArgumentException(\sprintf('PELLET_GRAMS_PER_AUGER_SECOND doit être positif, %s reçu.', $gramsPerAugerSecond));
        }
        $perDay = DailyDeliveries::perDay($deliveries);
        $reference = self::reference($perDay, $siloChecks);
        if (null === $reference) {
            return null;
        }
        [$date, $remainingKg, $fromSiloCheck] = $reference;

        $delivered = 0;
        foreach ($perDay as $delivery) {
            if ($delivery->date->format('Y-m-d') > $date->format('Y-m-d')) {
                $delivered += $delivery->massKg;
            }
        }

        $byDate = [];
        foreach ($days as $day) {
            $byDate[$day->getDate()->format('Y-m-d')] = $day;
        }
        $rate = self::rate($days, $gramsPerAugerSecond);
        $burned = 0.0;
        $withoutMeasurement = 0;
        $utc = new \DateTimeZone('UTC');
        $start = new \DateTimeImmutable($date->format('Y-m-d'), $utc)->modify('+1 day');
        $end = new \DateTimeImmutable($today->format('Y-m-d'), $utc);
        if ($start <= $end) {
            foreach (new \DatePeriod($start, new \DateInterval('P1D'), $end, \DatePeriod::INCLUDE_END_DATE) as $day) {
                $measurement = $byDate[$day->format('Y-m-d')] ?? null;
                if (null !== $measurement) {
                    $burned += self::kilograms($measurement, $gramsPerAugerSecond);
                } elseif ($day->format('Y-m-d') < $end->format('Y-m-d')) {
                    ++$withoutMeasurement;
                    $burned += $rate ?? $annualRateKgPerDay ?? 0.0;
                }
            }
        }
        if ($withoutMeasurement > self::MAX_DAYS_WITHOUT_MEASUREMENT) {
            return null;
        }

        $burned = round($burned, 1);
        $projection = max($rate ?? 0.0, $annualRateKgPerDay ?? 0.0);
        $emptyAround = $projection <= 0.0 ? null : $today->modify(\sprintf('+%d days', (int) floor(max(0.0, $remainingKg + $delivered - (1 + self::UNCERTAINTY) * $burned) / $projection)));

        return new self($gramsPerAugerSecond, $date, $fromSiloCheck, $remainingKg, $delivered, $burned, $withoutMeasurement, $rate, $annualRateKgPerDay, $emptyAround, $emptyAround?->modify(\sprintf('-%d days', self::DELIVERY_LEAD_DAYS)));
    }

    /**
     * @param list<Delivery>  $deliveries
     * @param list<SiloCheck> $siloChecks
     */
    public static function referenceDate(array $deliveries, array $siloChecks): ?\DateTimeImmutable
    {
        return self::reference(DailyDeliveries::perDay($deliveries), $siloChecks)[0] ?? null;
    }

    private static function kilograms(Day $day, float $gramsPerAugerSecond): float
    {
        return $day->getTotalAuger() * $gramsPerAugerSecond / 1000;
    }

    public function stockKg(): float
    {
        return $this->referenceRemainingKg + $this->deliveredSinceKg - $this->burnedKg;
    }

    public function stockMinKg(): float
    {
        return $this->stockKg() - self::UNCERTAINTY * $this->burnedKg;
    }

    public function stockMaxKg(): float
    {
        return $this->stockKg() + self::UNCERTAINTY * $this->burnedKg;
    }

    /**
     * @param list<DailyDeliveries> $deliveries
     * @param list<SiloCheck>       $siloChecks
     *
     * @return array{0: \DateTimeImmutable, 1: int, 2: bool}|null
     */
    private static function reference(array $deliveries, array $siloChecks): ?array
    {
        $reference = null;
        foreach ($deliveries as $delivery) {
            if (null !== $delivery->remainingKg && (null === $reference || $delivery->date > $reference[0])) {
                $reference = [$delivery->date, $delivery->remainingKg + $delivery->massKg, false];
            }
        }
        foreach ($siloChecks as $siloCheck) {
            if (null === $reference || $siloCheck->getDate() >= $reference[0]) {
                $reference = [$siloCheck->getDate(), $siloCheck->getRemainingKg(), true];
            }
        }

        return $reference;
    }

    /**
     * @param list<Day> $days
     */
    private static function rate(array $days, float $gramsPerAugerSecond): ?float
    {
        $completeDays = \array_slice(array_values(array_filter($days, static fn (Day $day): bool => $day->isComplete())), -self::RATE_DAYS);
        if (\count($completeDays) < self::MINIMUM_RATE_DAYS) {
            return null;
        }

        return round(array_sum(array_map(static fn (Day $day): float => self::kilograms($day, $gramsPerAugerSecond), $completeDays)) / \count($completeDays), 1);
    }
}
