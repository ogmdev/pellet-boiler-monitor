<?php

declare(strict_types=1);

namespace App\Tests\Logfile;

use App\Analysis\Minute;
use App\Logfile\LogfileImporter;
use App\Repository\MeasurementRepository;
use App\Tests\ServiceAccess;
use App\Tests\TestFixtures;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class LogfileImporterTest extends KernelTestCase
{
    use ServiceAccess;
    use TestFixtures;

    protected function setUp(): void
    {
        self::bootKernel();
        self::recreateDatabase(self::service(EntityManagerInterface::class));
    }

    public function testErasesMeasurementsFromAClockThatRanAheadOnReimport(): void
    {
        $importer = self::service(LogfileImporter::class);
        $rows = [
            ['29.10.2026 21:19:38', 99],
            ['29.10.2026 21:20:38', 99],
            ['29.10.2026 23:22:00', 99],
            ['29.10.2026 23:23:00', 99],
        ];
        $importer->import('touch_20261029.csv', self::logfile($rows));
        self::assertSame('2026-10-29 22:23:00', self::service(MeasurementRepository::class)->lastRecordedAt()?->format('Y-m-d H:i:s'));

        $importer->import('touch_20261029.csv', self::logfile([...$rows, ['29.10.2026 21:31:00', 99], ['29.10.2026 21:32:00', 99]]));

        $measurements = self::service(MeasurementRepository::class)->between(
            new \DateTimeImmutable('2026-10-29 00:00', new \DateTimeZone('UTC')),
            new \DateTimeImmutable('2026-10-30 00:00', new \DateTimeZone('UTC')),
        );
        self::assertSame(
            ['20:19:38', '20:20:38', '20:31:00', '20:32:00'],
            array_map(static fn (Minute $measurement): string => $measurement->recordedAt->format('H:i:s'), $measurements),
        );
    }

    public function testKeepsThePreviousDayWhenTheClockIsSetBackThroughTheDayBefore(): void
    {
        $importer = self::service(LogfileImporter::class);
        $importer->import('touch_20261112.csv', self::logfile([
            ['12.11.2026 00:03:49', 99],
            ['12.11.2026 12:22:25', 99],
            ['12.11.2026 23:59:25', 99],
            ['13.11.2026 00:00:25', 99],
        ]));

        $importer->import('touch_20261113.csv', self::logfile([
            ['13.11.2026 00:03:25', 99],
            ['12.11.2026 00:09:00', 99],
            ['12.11.2026 23:09:00', 99],
            ['13.11.2026 00:00:00', 99],
            ['13.11.2026 00:01:00', 99],
        ]));

        $measurements = self::service(MeasurementRepository::class)->between(
            new \DateTimeImmutable('2026-11-11 00:00', new \DateTimeZone('UTC')),
            new \DateTimeImmutable('2026-11-14 00:00', new \DateTimeZone('UTC')),
        );
        self::assertSame(
            ['2026-11-11 23:03:49', '2026-11-12 11:22:25', '2026-11-12 22:59:25', '2026-11-12 23:00:00', '2026-11-12 23:01:00'],
            array_map(static fn (Minute $measurement): string => $measurement->recordedAt->format('Y-m-d H:i:s'), $measurements),
        );
    }
}
