<?php

declare(strict_types=1);

namespace App\Analysis;

final readonly class CircuitSummary
{
    public function __construct(
        public int $pumpMinutes,
        public ?float $averageSetpoint,
        public ?float $averageFlow,
        public ?float $averageDeviation,
        public ?float $onTargetShare,
        public int $boundedMinutes,
        public ?int $minutesAtMinimum,
        public ?int $minutesAtMaximum,
    ) {
    }
}
