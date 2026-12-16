<?php

declare(strict_types=1);

namespace App\Tests\Monitoring;

use App\Analysis\Minute;
use App\Monitoring\LegionellaRise;
use App\Tests\TestFixtures;
use PHPUnit\Framework\TestCase;

final class LegionellaRiseTest extends TestCase
{
    use TestFixtures;

    public function testAnUnfinishedRiseTellsTheMissingTime(): void
    {
        $day = self::completeDay('2026-11-01', 12, 1000.0, 5000.0, 200.0);
        $day->updateDetails([], ['dhw' => ['low' => 10.0, 'slots' => [['start' => '03:30', 'end' => '06:30', 'setpoint' => 65.0]]]], []);

        $rise = LegionellaRise::from($day, $this->ramp('2026-11-01 05:00', 58.8, 36), new \DateTimeZone('Europe/Paris'));

        self::assertNotNull($rise);
        self::assertSame(62.4, $rise->maximum);
        self::assertSame('06:36', $rise->maximumAt);
        self::assertSame('06:30', $rise->slotEnd);
        self::assertNull($rise->reachedAt);
        self::assertSame(0.1, $rise->slopeKPerMinute);
        self::assertSame(26, $rise->missingMinutes);
        self::assertSame(25, $rise->minutesAboveThreshold);
    }

    public function testASlotEndingAtMidnightKeepsItsMargin(): void
    {
        $day = self::completeDay('2026-11-01', 12, 1000.0, 5000.0, 200.0);
        $day->updateDetails([], ['dhw' => ['low' => 10.0, 'slots' => [['start' => '22:00', 'end' => '00:00', 'setpoint' => 65.0]]]], []);

        $rise = LegionellaRise::from($day, $this->ramp('2026-11-01 22:00', 63.0, 30), new \DateTimeZone('Europe/Paris'));

        self::assertNotNull($rise);
        self::assertSame('23:20', $rise->reachedAt);
        self::assertSame(40, $rise->marginMinutes);
        self::assertSame(31, $rise->minutesAboveThreshold);
    }

    /**
     * @return list<Minute>
     */
    private function ramp(string $startUtc, float $flow, int $minutes): array
    {
        $start = new \DateTimeImmutable($startUtc, new \DateTimeZone('UTC'));

        return array_map(
            static fn (int $minute): Minute => new Minute(recordedAt: $start->modify(\sprintf('+%d minutes', $minute)), status: 99, dhw: round($flow + 0.1 * $minute, 1)),
            range(0, $minutes),
        );
    }
}
