<?php

declare(strict_types=1);

namespace App\Tests\Analysis;

use App\Analysis\DaySummary;
use App\Analysis\DhwChargeRelation;
use App\Analysis\Minute;
use App\Analysis\Phase;
use App\Entity\DhwCharge;
use App\Logfile\LogfileImporter;
use App\Repository\CycleRepository;
use App\Repository\DayRepository;
use App\Repository\DhwChargeRepository;
use App\Tests\ServiceAccess;
use App\Tests\TestFixtures;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class RecalculationTest extends KernelTestCase
{
    use ServiceAccess;
    use TestFixtures;

    public function testAStartIsATransitionToStatusOneOrTwo(): void
    {
        $summary = DaySummary::of($this->measurements([99, 1, 2, 3, 4, 5, 99, 4, 5, 99, 2, 3, 7, 4, 5]), null);

        self::assertSame(2, $summary->starts);
    }

    public function testASuctionDuringIgnitionCountsASingleStart(): void
    {
        self::assertSame(1, DaySummary::of($this->measurements([99, 2, 7, 7, 2, 3, 4, 5, 99]), null)->starts);
        self::assertSame(2, DaySummary::of($this->measurements([99, 2, 3, 4, 5, 7, 2, 3, 4, 5, 99]), null)->starts);
        self::assertSame(0, DaySummary::of($this->measurements([2, 3, 4]), 2)->starts);
    }

    public function testAStartBegunTheDayBeforeCountsOnce(): void
    {
        self::assertSame(0, DaySummary::of($this->measurements([2, 2, 3, 4]), 2)->starts);
        self::assertSame(1, DaySummary::of($this->measurements([2, 2, 3, 4]), 99)->starts);
        self::assertSame(1, DaySummary::of($this->measurements([2, 2, 3, 4]), null)->starts);
    }

    public function testTheAugerCountsItsShareOfEachMinuteByPhase(): void
    {
        $measurements = $this->measurements([99, 2, 2, 3, 4, 4, 5, 7], augerAndPause: [[0.0, 1.0], [50.0, 20.0], [30.0, 0.0], [0.0, 0.0], [17.0, 85.0], [18.0, 84.0], [0.0, 1.0], [5.0, 5.0]]);

        $summary = DaySummary::of($measurements, null);

        self::assertSame(102.9, $summary->ignitionAuger);
        self::assertSame(20.6, $summary->combustionAuger);
        self::assertSame(0.0, $summary->burnoutAuger);
        self::assertSame(153.4, $summary->totalAuger);
    }

    public function testDegreeHoursAccumulateTheGapBelowTheBaseAndCoverMinutesWithoutSensor(): void
    {
        $measurements = $this->measurements(array_fill(0, 180, 99), outdoorTemperatures: array_map(static fn (int $minute): ?float => match (intdiv($minute, 60)) {
            0 => 12.0,
            1 => 21.0,
            default => null,
        }, range(0, 179)));

        self::assertSame(9.0, DaySummary::of($measurements, null)->degreeHours);
        self::assertSame(6.0, DaySummary::of(\array_slice($measurements, 0, 120), null)->degreeHours);
        $withoutSensor = $this->measurements([99], outdoorTemperatures: [null]);
        self::assertNull(DaySummary::of($withoutSensor, null)->degreeHours);
    }

    public function testATouchLogfileExtractGivesTheReferenceScriptValues(): void
    {
        self::bootKernel();
        self::recreateDatabase(self::service(EntityManagerInterface::class));

        self::service(LogfileImporter::class)->import('touch_20261027.csv', (string) file_get_contents(__DIR__.'/touch_20261027_excerpt.csv'));

        $day = self::service(DayRepository::class)->find('2026-10-27');
        self::assertNotNull($day);
        self::assertSame(210, $day->getMinutes());
        self::assertSame(2, $day->getStarts());
        self::assertSame(1046.8, $day->getTotalAuger());
        self::assertSame(257.1, $day->getIgnitionAuger());
        self::assertSame(789.7, $day->getCombustionAuger());
        self::assertSame(0.0, $day->getBurnoutAuger());
        self::assertSame(10.0, $day->getDegreeHours());
        self::assertCount(3, self::service(CycleRepository::class)->startedBetween(new \DateTimeImmutable('2026-10-27 00:00'), new \DateTimeImmutable('2026-10-28 00:00')));
    }

    public function testHotWaterChargesAttachToCyclesAndTheDaySummary(): void
    {
        self::bootKernel();
        self::recreateDatabase(self::service(EntityManagerInterface::class));
        $importer = self::service(LogfileImporter::class);
        $importer->import('touch_20261101.csv', self::logfile(self::sundayWithLegionellaRise()));
        $importer->import('touch_20261103.csv', self::logfile(self::tuesdayWithDhwStart()));
        $charges = self::service(DhwChargeRepository::class);
        $paris = new \DateTimeZone('Europe/Paris');

        $sunday = self::service(DayRepository::class)->find('2026-11-01');
        self::assertNotNull($sunday);
        self::assertSame(1, $sunday->getDhwCharges());
        self::assertSame(45, $sunday->getDhwPumpMinutes());
        self::assertSame(1, $sunday->getStarts());
        self::assertSame(0, $sunday->getDhwStarts());
        self::assertSame(47.2, $sunday->getDhwTemperatureMin());
        self::assertSame(65.2, $sunday->getDhwTemperatureMax());
        self::assertTrue($sunday->reachedDhwTemperature(65.0));
        [$charge] = $charges->startedBetween(new \DateTimeImmutable('2026-11-01', $paris), new \DateTimeImmutable('2026-11-02', $paris));
        self::assertSame('03:30', $charge->getStartedAt()->setTimezone($paris)->format('H:i'));
        self::assertSame('04:14', $charge->getEndedAt()->setTimezone($paris)->format('H:i'));
        self::assertSame(Phase::Combustion, $charge->getStartPhase());
        self::assertSame(DhwChargeRelation::DuringCycle, $charge->getRelation());
        self::assertSame([47.2, 65.2, 74.0, 61.0], [$charge->getDhwTemperatureStart(), $charge->getDhwTemperatureEnd(), $charge->getBoilerTemperatureStart(), $charge->getBoilerTemperatureMin()]);

        $tuesday = self::service(DayRepository::class)->find('2026-11-03');
        self::assertNotNull($tuesday);
        self::assertSame(1, $tuesday->getDhwCharges());
        self::assertSame(47, $tuesday->getDhwPumpMinutes());
        self::assertSame(1, $tuesday->getStarts());
        self::assertSame(1, $tuesday->getDhwStarts());
        self::assertFalse($tuesday->reachedDhwTemperature(65.0));
        [$charge] = $charges->startedBetween(new \DateTimeImmutable('2026-11-03', $paris), new \DateTimeImmutable('2026-11-04', $paris));
        self::assertSame('04:20', $charge->getStartedAt()->setTimezone($paris)->format('H:i'));
        self::assertSame(Phase::Off, $charge->getStartPhase());
        self::assertSame(DhwChargeRelation::StartCaused, $charge->getRelation());
        self::assertSame([44.0, 55.5, 70.0, 57.0], [$charge->getDhwTemperatureStart(), $charge->getDhwTemperatureEnd(), $charge->getBoilerTemperatureStart(), $charge->getBoilerTemperatureMin()]);
    }

    public function testThePumpPausesOfOctoberThirtiethMakeASingleCharge(): void
    {
        self::bootKernel();
        self::recreateDatabase(self::service(EntityManagerInterface::class));
        self::service(LogfileImporter::class)->import('touch_20261030.csv', self::logfile(self::fridayOctoberThirtieth()));
        $paris = new \DateTimeZone('Europe/Paris');

        $charges = self::service(DhwChargeRepository::class)->startedBetween(new \DateTimeImmutable('2026-10-30', $paris), new \DateTimeImmutable('2026-10-31', $paris));
        self::assertCount(1, $charges);
        [$charge] = $charges;
        self::assertSame(['04:22', '04:22', '06:03'], [$charge->getDemandedAt()->setTimezone($paris)->format('H:i'), $charge->getStartedAt()->setTimezone($paris)->format('H:i'), $charge->getEndedAt()->setTimezone($paris)->format('H:i')]);
        self::assertSame(92, $charge->getMinutes());
        self::assertSame([29.7, 56.5, 72.0, 59.3], [$charge->getDhwTemperatureStart(), $charge->getDhwTemperatureEnd(), $charge->getBoilerTemperatureStart(), $charge->getBoilerTemperatureMin()]);
        self::assertSame(Phase::Ignition, $charge->getStartPhase());
        self::assertSame(DhwChargeRelation::DuringCycle, $charge->getRelation());
        $day = self::service(DayRepository::class)->find('2026-10-30');
        self::assertNotNull($day);
        self::assertSame([1, 92, 1, 0], [$day->getDhwCharges(), $day->getDhwPumpMinutes(), $day->getStarts(), $day->getDhwStarts()]);
    }

    public function testAChargeAcrossMidnightIsCompletedByTheNextDayLogfile(): void
    {
        self::bootKernel();
        self::recreateDatabase(self::service(EntityManagerInterface::class));
        $importer = self::service(LogfileImporter::class);
        $rows = [];
        $start = new \DateTimeImmutable('2026-11-04 23:30:38');
        for ($minute = 0; $minute < 60; ++$minute) {
            $rows[] = [
                $start->modify(\sprintf('+%d minutes', $minute))->format('d.m.Y H:i:s'),
                match (true) {
                    $minute < 22 => 99,
                    $minute < 27 => 2,
                    $minute < 50 => 4,
                    default => 5,
                },
                70.0,
                45.0,
                $minute >= 20 ? 55.0 : 15.0,
                $minute >= 26 && $minute < 40,
            ];
        }
        $importer->import('touch_20261104.csv', self::logfile(\array_slice($rows, 0, 30)));
        $importer->import('touch_20261105.csv', self::logfile(\array_slice($rows, 30)));
        $paris = new \DateTimeZone('Europe/Paris');

        $charges = self::service(DhwChargeRepository::class)->startedBetween(new \DateTimeImmutable('2026-11-04', $paris), new \DateTimeImmutable('2026-11-05', $paris));
        self::assertCount(1, $charges);
        [$charge] = $charges;
        self::assertSame(['23:50', '23:56', '00:09'], [$charge->getDemandedAt()->setTimezone($paris)->format('H:i'), $charge->getStartedAt()->setTimezone($paris)->format('H:i'), $charge->getEndedAt()->setTimezone($paris)->format('H:i')]);
        self::assertSame(14, $charge->getMinutes());
        self::assertSame(1, $charge->getStarts());
        $previousDay = self::service(DayRepository::class)->find('2026-11-04');
        self::assertNotNull($previousDay);
        self::assertSame([1, 1], [$previousDay->getDhwCharges(), $previousDay->getDhwStarts()]);
        $nextDay = self::service(DayRepository::class)->find('2026-11-05');
        self::assertNotNull($nextDay);
        self::assertSame([0, 0], [$nextDay->getDhwCharges(), $nextDay->getDhwStarts()]);
    }

    public function testHotWaterStartsCountOnTheDayTheyHappen(): void
    {
        $measurements = $this->measurements([2, 3, 4, 4, 4, 4]);
        $before = new \DateTimeImmutable('2026-10-25 23:58', new \DateTimeZone('UTC'));
        $charge = new DhwCharge($before, $measurements[1]->recordedAt, $measurements[3]->recordedAt, 3, null, null, null, null, Phase::Off->value, 1);
        $previousDayCharge = new DhwCharge($before, $before->modify('+1 minute'), $measurements[0]->recordedAt, 1, null, null, null, null, Phase::Off->value, 1);

        $summary = DaySummary::of($measurements, 99, [$charge, $previousDayCharge]);
        self::assertSame([1, 1, 1], [$summary->starts, $summary->dhwStarts, $summary->dhwCharges]);

        $summary = DaySummary::of($measurements, 2, [$charge]);
        self::assertSame([0, 0, 1], [$summary->starts, $summary->dhwStarts, $summary->dhwCharges]);
    }

    /**
     * @param non-empty-list<int>       $statuses
     * @param list<array{float, float}> $augerAndPause
     * @param list<?float>              $outdoorTemperatures
     *
     * @return non-empty-list<Minute>
     */
    private function measurements(array $statuses, array $augerAndPause = [], array $outdoorTemperatures = []): array
    {
        $start = new \DateTimeImmutable('2026-10-26 00:00', new \DateTimeZone('UTC'));

        return array_map(static fn (int $status, int $minute): Minute => new Minute(
            recordedAt: $start->modify(\sprintf('+%d minutes', $minute)),
            status: $status,
            outdoorTemperature: [] === $outdoorTemperatures ? 12.3 : $outdoorTemperatures[$minute],
            boilerTemperature: 70.0,
            auger: $augerAndPause[$minute][0] ?? 0.0,
            augerPause: $augerAndPause[$minute][1] ?? 1.0,
        ), $statuses, array_keys($statuses));
    }
}
