<?php

declare(strict_types=1);

namespace App\Tests\Monitoring;

use App\Analysis\DaySummary;
use App\Analysis\Phase;
use App\Entity\Day;
use App\Monitoring\Charts;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\IdentityTranslator;
use Symfony\UX\Chartjs\Builder\ChartBuilder;
use Symfony\UX\Chartjs\Model\Chart;

final class ChartsTest extends TestCase
{
    public function testOutdoorTemperatureDrawsTheAverageInsideTheMinimumToMaximumBand(): void
    {
        $chart = $this->perDay([
            $this->day('2026-10-20', 1440, 4.26, -1.0, 9.5),
            $this->day('2026-10-21', 600, 6.0, 3.0, 8.0),
        ])['outdoor'];

        self::assertSame(Chart::TYPE_LINE, $chart->getType());
        [$maximum, $average, $minimum] = ChartSeries::from($chart);
        self::assertSame([9.5, 8.0], $maximum['data']);
        self::assertSame([4.3, 6.0], $average['data']);
        self::assertSame([-1.0, 3.0], $minimum['data']);
        self::assertSame('+2', $maximum['fill']);
        self::assertSame(['--outdoor', '--surface'], $average['pointBackgroundColor']);
    }

    public function testCombustionPerStartLeavesAGapOnDaysWithoutStarts(): void
    {
        $chart = $this->perDay([
            $this->day('2026-10-20', 1440, 5.0, 1.0, 9.0, 4, 62),
            $this->day('2026-10-21', 1440, 5.0, 1.0, 9.0, 0, 0),
        ])['combustion'];

        self::assertSame(['20/10', '21/10'], $chart->getData()['labels']);
        self::assertSame([16.0, null], ChartSeries::from($chart)[0]['data']);
    }

    public function testTheAugerStacksByPhaseAndRelatesToDegreeDaysOfCompleteDays(): void
    {
        $charts = new Charts(new ChartBuilder(), new IdentityTranslator())->perDay([
            $this->day('2026-10-25', 1497, 12.5, 8.0, 17.0, 18, 362, 1071.4, 3376.8, 137.7),
            $this->day('2026-10-26', 1437, 13.2, 9.0, 18.0, 23, 360, 1842.9, 2970.3, 115.7),
            $this->day('2026-10-28', 1330, 15.1, 10.0, 20.0, 16, 310, 1200.0, 2831.4, 65.4),
        ], new \DateTimeImmutable('2026-10-25 18:00'));

        self::assertSame(Chart::TYPE_BAR, $charts['auger']->getType());
        [$ignition, $combustion, $end] = ChartSeries::from($charts['auger']);
        self::assertSame([1071.0, 1843.0, null, 1200.0], $ignition['data']);
        self::assertSame([3377.0, 2970.0, null, 2831.0], $combustion['data']);
        self::assertSame([0.0, 0.0, null, 0.0], $end['data']);

        $scatter = ChartSeries::from($charts['augerByDegreeDays']);
        self::assertSame('chart.before_last_setting', $scatter[0]['label']);
        self::assertSame([['x' => 5.7, 'y' => 4448.0]], $scatter[0]['data']);
        self::assertSame('chart.since_last_setting', $scatter[1]['label']);
        self::assertSame([['x' => 4.8, 'y' => 4813.0]], $scatter[1]['data']);
    }

    public function testDaysWithoutMeasurementStayOnTheAxisWithoutValue(): void
    {
        $charts = $this->perDay([
            $this->day('2026-10-30', 1440, 5.0, 1.0, 9.0, 3),
            $this->day('2026-11-02', 1440, 7.0, 2.0, 11.0, 5),
        ]);

        foreach (['outdoor', 'phases', 'starts', 'combustion'] as $key) {
            self::assertSame(['30/10', '31/10', '01/11', '02/11'], $charts[$key]->getData()['labels'], $key);
        }
        self::assertSame([3, null, null, 5], ChartSeries::from($charts['starts'])[0]['data']);
        self::assertSame([9.0, null, null, 11.0], ChartSeries::from($charts['outdoor'])[0]['data']);
    }

    public function testEveryNamedColorIsDefinedInBothThemes(): void
    {
        ThemeColors::assertDefinedInEveryTheme(
            [
                ...array_values($this->perDay([$this->day('2026-10-20', 1440, 5.0, 1.0, 9.0, 4, 62), $this->day('2026-10-21', 600, 6.0, 3.0, 8.0)])),
                ...array_values(new Charts(new ChartBuilder(), new IdentityTranslator())->forDay([], new \DateTimeZone('UTC'))),
            ],
            array_map(static fn (Phase $phase): string => $phase->color(), Phase::cases()),
        );
    }

    public function testAChartBuiltFromOutsideKeepsTheThemeUnderItsOwnOptions(): void
    {
        $chart = new Charts(new ChartBuilder(), new IdentityTranslator())->chart(Chart::TYPE_LINE, ['2021'], [], [
            'scales' => ['y' => ['beginAtZero' => true]],
        ]);

        $axis = ['ticks' => ['color' => '--muted'], 'title' => ['color' => '--muted'], 'grid' => ['color' => '--grid'], 'border' => ['color' => '--grid']];
        self::assertSame(['x' => $axis, 'y' => [...$axis, 'beginAtZero' => true]], $chart->getOptions()['scales']);
        self::assertFalse($chart->getOptions()['animation']);
    }

    /**
     * @param list<Day> $days
     *
     * @return array<string, Chart>
     */
    private function perDay(array $days): array
    {
        return new Charts(new ChartBuilder(), new IdentityTranslator())->perDay($days, null);
    }

    private function day(string $date, int $minutes, float $average, float $minimum, float $maximum, int $starts = 0, int $combustion = 0, float $ignitionAuger = 0.0, float $combustionAuger = 0.0, ?float $degreeHours = null): Day
    {
        $day = new Day(new \DateTimeImmutable($date));
        $day->update(new DaySummary(
            minutes: $minutes,
            outdoorTemperatureAverage: $average,
            outdoorTemperatureMin: $minimum,
            outdoorTemperatureMax: $maximum,
            boilerTemperatureAverage: null,
            starts: $starts,
            ignitionMinutes: 0,
            combustionMinutes: $combustion,
            burnoutMinutes: 0,
            circuitPumpMinutes: 0,
            dhwPumpMinutes: 0,
            totalAuger: $ignitionAuger + $combustionAuger,
            ignitionAuger: $ignitionAuger,
            combustionAuger: $combustionAuger,
            burnoutAuger: 0.0,
            degreeHours: $degreeHours,
            dhwCharges: 0,
            dhwStarts: 0,
            dhwTemperatureMin: null,
            dhwTemperatureMax: null,
            combustionDraught: null,
            combustionDraughtSetpoint: null,
        ));

        return $day;
    }
}
