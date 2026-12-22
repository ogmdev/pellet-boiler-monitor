<?php

declare(strict_types=1);

namespace App\Analysis;

final readonly class Slot
{
    public function __construct(
        public string $start,
        public string $end,
        public float $setpoint,
    ) {
    }

    public function startMinute(): int
    {
        return Calc::minutes($this->start);
    }

    public function endMinute(): int
    {
        return Calc::endMinutes($this->end);
    }
}
