<?php

declare(strict_types=1);

namespace App\Monitoring;

use App\Entity\Delivery;

final readonly class DeliverySummary
{
    /**
     * @param list<ConsumptionPeriod> $periods
     */
    private function __construct(
        public int $deliveredKg,
        public int $spendingCents,
        public array $periods,
        public ?ConsumptionPeriod $overall,
    ) {
    }

    /**
     * @param list<Delivery> $deliveries
     */
    public static function from(array $deliveries): self
    {
        $periods = self::periods($deliveries);

        return new self(
            array_sum(array_map(static fn (Delivery $delivery): int => $delivery->getMassKg(), $deliveries)),
            array_sum(array_map(static fn (Delivery $delivery): int => $delivery->getCostCents(), $deliveries)),
            $periods,
            self::overall($periods),
        );
    }

    public function reference(): ?ConsumptionPeriod
    {
        $reference = $this->overall ?? $this->periods[0] ?? null;

        return true === $reference?->inconsistent() ? null : $reference;
    }

    /**
     * @param list<Delivery> $deliveries
     *
     * @return list<ConsumptionPeriod>
     */
    private static function periods(array $deliveries): array
    {
        $periods = [];
        $days = DailyDeliveries::perDay($deliveries);
        $last = array_last($days);
        $start = null;
        $delivered = 0;
        $spending = 0;

        foreach ($days as $day) {
            if (null !== $start && (null !== $day->remainingKg || $day === $last)) {
                $periods[] = new ConsumptionPeriod(
                    $start->date,
                    $day->date,
                    (int) $start->remainingKg + $delivered - (int) $day->remainingKg,
                    $spending,
                    null !== $day->remainingKg,
                );
            }
            if (null !== $day->remainingKg) {
                $start = $day;
                $delivered = 0;
                $spending = 0;
            }
            if (null !== $start) {
                $delivered += $day->massKg;
                $spending += $day->costCents;
            }
        }

        return $periods;
    }

    /**
     * @param list<ConsumptionPeriod> $periods
     */
    private static function overall(array $periods): ?ConsumptionPeriod
    {
        if (\count($periods) < 2) {
            return null;
        }
        $last = array_last($periods);

        return new ConsumptionPeriod(
            $periods[0]->start,
            $last->end,
            array_sum(array_map(static fn (ConsumptionPeriod $period): int => $period->consumptionKg, $periods)),
            array_sum(array_map(static fn (ConsumptionPeriod $period): int => $period->spendingCents, $periods)),
            $last->exact,
        );
    }
}
