<?php

declare(strict_types=1);

namespace App\Tests\Analysis;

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

        self::assertSame([
            ['start' => '00:01', 'end' => '07:00', 'minutes' => 419],
            ['start' => '07:05', 'end' => '08:05', 'minutes' => 60],
            ['start' => '08:06', 'end' => '12:22', 'minutes' => 256],
        ], $gaps);
    }
}
