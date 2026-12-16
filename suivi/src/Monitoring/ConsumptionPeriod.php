<?php

declare(strict_types=1);

namespace App\Monitoring;

final readonly class ConsumptionPeriod
{
    private const float DAYS_PER_YEAR = 365.25;

    public function __construct(
        public \DateTimeImmutable $start,
        public \DateTimeImmutable $end,
        public int $consumptionKg,
        public int $spendingCents,
        public bool $exact,
    ) {
    }

    public function inconsistent(): bool
    {
        return $this->consumptionKg < 0;
    }

    public function days(): int
    {
        return (int) $this->start->diff($this->end)->days;
    }

    public function years(): float
    {
        return $this->days() / self::DAYS_PER_YEAR;
    }

    public function kgPerDay(): float
    {
        return $this->consumptionKg / $this->days();
    }

    public function kgPerYear(): float
    {
        return $this->consumptionKg / $this->years();
    }

    public function spendingCentsPerYear(): float
    {
        return $this->spendingCents / $this->years();
    }
}
