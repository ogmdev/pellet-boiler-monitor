<?php

declare(strict_types=1);

namespace App\Tests\Analysis;

use App\Analysis\Gap;
use App\Analysis\Gaps;
use PHPUnit\Framework\TestCase;

final class GapsTest extends TestCase
{
    public function testAMeasurementGapIsBoundedToTheDayAndIgnoresSmallJumps(): void
    {
        $utc = new \DateTimeZone('UTC');
        $paris = new \DateTimeZone('Europe/Paris');
        $timestamps = array_map(
            static fn (string $time): \DateTimeImmutable => new \DateTimeImmutable($time, $utc),
            ['2026-11-11 22:58', '2026-11-11 23:00', '2026-11-12 06:00', '2026-11-12 06:01', '2026-11-12 06:04', '2026-11-12 07:05', '2026-11-12 11:22'],
        );

        $gaps = Gaps::forDay([null, ...$timestamps, null], new \DateTimeImmutable('2026-11-12', $paris), new \DateTimeImmutable('2026-11-13', $paris), $paris);

        self::assertEquals([
            new Gap('00:01', '07:00', 419),
            new Gap('07:05', '08:05', 60),
            new Gap('08:06', '12:22', 256),
        ], $gaps);
    }
}
