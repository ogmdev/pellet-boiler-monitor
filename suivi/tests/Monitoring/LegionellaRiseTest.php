<?php

declare(strict_types=1);

namespace App\Tests\Monitoring;

use App\Analysis\DailySchedule;
use App\Analysis\Minute;
use App\Analysis\Slot;
use App\Monitoring\LegionellaRise;
use App\Tests\TestFixtures;
use PHPUnit\Framework\TestCase;

final class LegionellaRiseTest extends TestCase
{
    use TestFixtures;

    public function testAnUnfinishedRiseTellsTheMissingTime(): void
    {
        $day = self::completeDay('2026-11-01', 12, 1000.0, 5000.0, 200.0);
        $day->updateDetails([], ['dhw' => new DailySchedule(10.0, [new Slot('03:30', '06:30', 65.0)])], []);

        $rise = LegionellaRise::from($day, $this->ramp('2026-11-01 05:00', 58.8, 36), new \DateTimeZone('Europe/Paris'), 65.0);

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
        $day->updateDetails([], ['dhw' => new DailySchedule(10.0, [new Slot('22:00', '00:00', 65.0)])], []);

        $rise = LegionellaRise::from($day, $this->ramp('2026-11-01 22:00', 63.0, 30), new \DateTimeZone('Europe/Paris'), 64.0);

        self::assertNotNull($rise);
        self::assertSame('23:10', $rise->reachedAt);
        self::assertSame(50, $rise->marginMinutes);
        self::assertSame(31, $rise->minutesAboveThreshold);
    }

    public function testATargetUnderSixtyDegreesStillDetectsTheRise(): void
    {
        $day = self::completeDay('2026-11-01', 12, 1000.0, 5000.0, 200.0);
        $day->updateDetails([], ['dhw' => new DailySchedule(10.0, [new Slot('03:30', '06:30', 58.0)])], []);

        $rise = LegionellaRise::from($day, $this->ramp('2026-11-01 05:00', 55.0, 40), new \DateTimeZone('Europe/Paris'), 58.0);

        self::assertNotNull($rise);
        self::assertSame(59.0, $rise->maximum);
        self::assertSame('06:30', $rise->reachedAt);
        self::assertSame(0, $rise->minutesAboveThreshold);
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
