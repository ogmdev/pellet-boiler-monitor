<?php

declare(strict_types=1);

namespace App\Analysis;

final readonly class DailySchedule
{
    /**
     * @param list<Slot> $slots
     */
    public function __construct(
        public float $low,
        public array $slots,
    ) {
    }
}
