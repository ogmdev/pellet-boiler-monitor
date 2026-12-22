<?php

declare(strict_types=1);

namespace App\Tests\Logfile;

use App\Logfile\LogfileParser;
use App\Logfile\UnreadableLogfileException;
use App\Tests\TestFixtures;
use App\Touch\BoilerTimezone;
use PHPUnit\Framework\TestCase;

final class LogfileParserTest extends TestCase
{
    use TestFixtures;

    public function testReadsTheMeasurementsOfALatin1Logfile(): void
    {
        $measurements = new LogfileParser(new BoilerTimezone('Europe/Paris'))->parse(self::logfile([['26.10.2026 07:02:38', 4, 72.2]]));

        self::assertCount(1, $measurements);
        self::assertEquals(new \DateTimeImmutable('2026-10-26 06:02:38', new \DateTimeZone('UTC')), $measurements[0]['recorded_at']);
        self::assertSame(4, $measurements[0]['status']);
        self::assertSame(72.2, $measurements[0]['boiler_temperature']);
        self::assertSame(12.3, $measurements[0]['outdoor_temperature']);
        self::assertSame(320.0, $measurements[0]['flame_temperature']);
        self::assertTrue($measurements[0]['pump1']);
        self::assertFalse($measurements[0]['dhw_pump']);
        self::assertSame(10.0, $measurements[0]['fan']);
    }

    public function testTellsApartBothPassesOfTheRepeatedHourAtTheClockChange(): void
    {
        $measurements = new LogfileParser(new BoilerTimezone('Europe/Paris'))->parse(self::logfile([
            ['25.10.2026 02:59:38', 99],
            ['25.10.2026 02:00:38', 99],
            ['25.10.2026 02:01:38', 99],
            ['25.10.2026 03:00:38', 99],
        ]));

        self::assertSame(
            ['2026-10-25 00:59:38', '2026-10-25 01:00:38', '2026-10-25 01:01:38', '2026-10-25 02:00:38'],
            array_map(static fn (array $m): string => $m['recorded_at'] instanceof \DateTimeImmutable ? $m['recorded_at']->format('Y-m-d H:i:s') : '', $measurements),
        );
    }

    public function testDropsRowsFromAClockThatRanAheadWhenTheTimeGoesBack(): void
    {
        $measurements = new LogfileParser(new BoilerTimezone('Europe/Paris'))->parse(self::logfile([
            ['29.10.2026 21:19:38', 99],
            ['29.10.2026 21:20:38', 99],
            ['29.10.2026 23:22:00', 99],
            ['29.10.2026 23:25:00', 99],
            ['29.10.2026 23:24:00', 99],
            ['29.10.2026 23:26:00', 99],
            ['29.10.2026 21:31:00', 99],
            ['29.10.2026 21:32:00', 99],
        ]));

        self::assertSame(
            ['20:19:38', '20:20:38', '20:31:00', '20:32:00'],
            array_map(static fn (array $measurement): string => $measurement['recorded_at'] instanceof \DateTimeImmutable ? $measurement['recorded_at']->format('H:i:s') : '', $measurements),
        );
    }

    public function testDropsRowsDatedBeforeTheLogfileDay(): void
    {
        $measurements = new LogfileParser(new BoilerTimezone('Europe/Paris'))->parse(self::logfile([
            ['13.11.2026 00:03:25', 99],
            ['13.11.2026 00:04:25', 99],
            ['12.11.2026 00:09:00', 99],
            ['12.11.2026 23:09:00', 99],
            ['12.11.2026 23:59:00', 99],
            ['13.11.2026 00:00:00', 99],
            ['13.11.2026 00:01:00', 99],
        ]), new \DateTimeImmutable('2026-11-13', new \DateTimeZone('Europe/Paris')));

        self::assertSame(
            ['2026-11-12 23:00:00', '2026-11-12 23:01:00'],
            array_map(static fn (array $measurement): string => $measurement['recorded_at'] instanceof \DateTimeImmutable ? $measurement['recorded_at']->format('Y-m-d H:i:s') : '', $measurements),
        );
    }

    public function testRejectsAFileThatIsNotATouchLogfile(): void
    {
        $this->expectException(UnreadableLogfileException::class);

        new LogfileParser(new BoilerTimezone('Europe/Paris'))->parse("a;b;c\r\n1;2;3\r\n");
    }
}
