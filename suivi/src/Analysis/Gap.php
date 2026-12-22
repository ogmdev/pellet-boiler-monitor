<?php

declare(strict_types=1);

namespace App\Analysis;

final readonly class Gap
{
    public function __construct(
        public string $start,
        public string $end,
        public int $minutes,
    ) {
    }
}
