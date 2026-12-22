<?php

declare(strict_types=1);

namespace App\Monitoring;

final readonly class CurveComparison
{
    /**
     * @param array{points: list<array{x: float, y: float, comfort: bool}>, medianDeviation: ?float, minutes: int}|null $comparison
     */
    public function __construct(
        public ?HeatingCurve $curve,
        public ?array $comparison,
        public ?\DateTimeImmutable $since,
        public bool $pending,
    ) {
    }
}
