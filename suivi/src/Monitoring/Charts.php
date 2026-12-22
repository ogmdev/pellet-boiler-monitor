<?php

declare(strict_types=1);

namespace App\Monitoring;

use App\Analysis\DaySummary;
use App\Analysis\Minute;
use App\Analysis\Phase;
use App\Entity\Day;
use App\Entity\Delivery;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\Chartjs\Builder\ChartBuilderInterface;
use Symfony\UX\Chartjs\Model\Chart;

final readonly class Charts
{
    private const array SERIES = ['--series-1', '--series-2', '--series-3'];
    private const string OUTDOOR = '--outdoor';
    private const string OUTDOOR_BAND = '--outdoor-band';
    private const string DHW = '--dhw';
    private const string SURFACE = '--surface';
    private const string INK = '--muted';
    private const string GRID = '--grid';
    public const string SETTING_CHANGE_MARKER = '•';
    private const int CURVE_MIN_OUTDOOR = -15;
    private const int CURVE_MAX_OUTDOOR = 20;

    public function __construct(
        private ChartBuilderInterface $builder,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @param list<Day>    $days
     * @param list<string> $settingChangeDays
     *
     * @return array{outdoor: Chart, phases: Chart, starts: Chart, combustion: Chart, byOutdoor: Chart, auger: Chart, augerByDegreeDays: Chart}
     */
    public function perDay(array $days, ?\DateTimeImmutable $lastSettingChange, array $settingChangeDays = []): array
    {
        $calendar = $this->calendar($days);
        $labels = array_map(static fn (string $date): string => substr($date, 8, 2).'/'.substr($date, 5, 2).(\in_array($date, $settingChangeDays, true) ? ' '.self::SETTING_CHANGE_MARKER : ''), array_keys($calendar));
        $calendar = array_values($calendar);

        return [
            'outdoor' => $this->outdoorPerDay($calendar, $labels),
            'phases' => $this->barsByPhase($calendar, $labels, static fn (Day $day, Phase $phase): float => round(match ($phase) {
                Phase::Ignition => $day->getIgnitionMinutes(),
                Phase::Combustion => $day->getCombustionMinutes(),
                default => $day->getBurnoutMinutes(),
            } / 60, 2), $this->translator->trans('chart.hours')),
            'starts' => $this->startsPerDay($calendar, $labels),
            'combustion' => $this->combustionPerStart($calendar, $labels),
            'byOutdoor' => $this->scatterBeforeAfter(
                $days,
                $lastSettingChange,
                static fn (Day $day): ?float => $day->getOutdoorTemperatureAverage(),
                static fn (Day $day): int => $day->getStarts(),
                $this->translator->trans('chart.average_outdoor_temperature'),
                $this->translator->trans('chart.starts_per_day'),
            ),
            'auger' => $this->barsByPhase($calendar, $labels, static fn (Day $day, Phase $phase): float => round(match ($phase) {
                Phase::Ignition => $day->getIgnitionAuger(),
                Phase::Combustion => $day->getCombustionAuger(),
                default => $day->getBurnoutAuger(),
            }), $this->translator->trans('chart.auger_seconds')),
            'augerByDegreeDays' => $this->scatterBeforeAfter(
                $days,
                $lastSettingChange,
                static fn (Day $day): ?float => self::rounded($day->getDegreeDays(), 1),
                static fn (Day $day): float => round($day->getTotalAuger()),
                $this->translator->trans('chart.degree_days', ['base' => DaySummary::DEGREE_HOURS_BASE]),
                $this->translator->trans('chart.auger_seconds_per_day'),
            ),
        ];
    }

    /**
     * @param list<Minute> $measurements
     *
     * @return array{temperatures: Chart, outdoor: Chart, dhw: Chart}
     */
    public function forDay(array $measurements, \DateTimeZone $timezone): array
    {
        $labels = array_map(static fn (Minute $measurement): string => $measurement->recordedAt->setTimezone($timezone)->format('H:i'), $measurements);

        return [
            'temperatures' => $this->chart(Chart::TYPE_LINE, $labels, [
                $this->minuteCurve($this->translator->trans('chart.boiler'), self::SERIES[0], $measurements, static fn (Minute $measurement): ?float => $measurement->boilerTemperature),
                $this->minuteCurve($this->translator->trans('chart.flow', ['circuit' => 1]), self::SERIES[1], $measurements, static fn (Minute $measurement): ?float => $measurement->flow1),
                $this->minuteCurve($this->translator->trans('chart.flow', ['circuit' => 2]), self::SERIES[2], $measurements, static fn (Minute $measurement): ?float => $measurement->flow2),
            ], $this->minuteOptions()),
            'outdoor' => $this->chart(
                Chart::TYPE_LINE,
                $labels,
                [$this->minuteCurve($this->translator->trans('chart.outdoor'), self::OUTDOOR, $measurements, static fn (Minute $measurement): ?float => $measurement->outdoorTemperature)],
                $this->minuteOptions(legend: false),
            ),
            'dhw' => $this->chart(Chart::TYPE_LINE, $labels, [
                $this->minuteCurve($this->translator->trans('chart.dhw'), self::DHW, $measurements, static fn (Minute $measurement): ?float => $measurement->dhw),
                [...$this->minuteCurve($this->translator->trans('chart.dhw_setpoint'), self::DHW, $measurements, static fn (Minute $measurement): ?float => $measurement->dhwSetpoint), 'borderWidth' => 1, 'borderDash' => [6, 4]],
                $this->minuteCurve($this->translator->trans('chart.boiler'), self::SERIES[0], $measurements, static fn (Minute $measurement): ?float => $measurement->boilerTemperature),
            ], $this->minuteOptions()),
        ];
    }

    /**
     * @param list<array{x: float, y: float, comfort: bool}> $points
     */
    public function heatingCurve(HeatingCurve $curve, array $points): Chart
    {
        $row = static fn (string $label, string $color, float $room, array $dashes): array => [
            'label' => $label,
            'showLine' => true,
            'borderColor' => $color,
            'backgroundColor' => $color,
            'borderWidth' => 2,
            'borderDash' => $dashes,
            'pointRadius' => 0,
            'pointHoverRadius' => 0,
            'data' => array_map(
                static fn (int $outdoor): array => ['x' => $outdoor, 'y' => round($curve->setpoint($outdoor, $room), 1)],
                range(self::CURVE_MIN_OUTDOOR, self::CURVE_MAX_OUTDOOR),
            ),
        ];
        $scatter = static fn (string $label, string $color, bool $comfort): array => [
            'label' => $label,
            'backgroundColor' => $color,
            'borderColor' => self::SURFACE,
            'borderWidth' => 1,
            'pointRadius' => 4,
            'pointHoverRadius' => 6,
            'data' => array_values(array_map(
                static fn (array $point): array => ['x' => $point['x'], 'y' => $point['y']],
                array_filter($points, static fn (array $point): bool => $point['comfort'] === $comfort),
            )),
        ];

        return $this->chart(Chart::TYPE_SCATTER, [], [
            $row($this->translator->trans('chart.curve_comfort'), self::SERIES[0], $curve->comfort, []),
            $row($this->translator->trans('chart.curve_reduced'), self::SERIES[1], $curve->reduced, [6, 4]),
            $scatter($this->translator->trans('chart.requested_setpoint_comfort'), self::SERIES[0], true),
            $scatter($this->translator->trans('chart.requested_setpoint_reduced'), self::SERIES[1], false),
        ], [
            'scales' => [
                'x' => ['title' => ['display' => true, 'text' => $this->translator->trans('chart.outdoor_temperature_read')]],
                'y' => ['title' => ['display' => true, 'text' => $this->translator->trans('chart.flow_setpoint')]],
            ],
        ]);
    }

    /**
     * @param list<?Day>   $calendar
     * @param list<string> $labels
     */
    private function outdoorPerDay(array $calendar, array $labels): Chart
    {
        $band = static fn (string $label, array $values): array => [
            'label' => $label,
            'borderColor' => self::OUTDOOR,
            'borderWidth' => 0,
            'pointRadius' => 0,
            'pointHoverRadius' => 0,
            'backgroundColor' => self::OUTDOOR_BAND,
            'data' => $values,
        ];

        return $this->chart(Chart::TYPE_LINE, $labels, [
            ['fill' => '+2', ...$band($this->translator->trans('chart.maximum'), $this->values($calendar, static fn (Day $day): ?float => self::rounded($day->getOutdoorTemperatureMax(), 1)))],
            $this->curve($this->translator->trans('chart.average'), self::OUTDOOR, $calendar, $this->values($calendar, static fn (Day $day): ?float => self::rounded($day->getOutdoorTemperatureAverage(), 1))),
            $band($this->translator->trans('chart.minimum'), $this->values($calendar, static fn (Day $day): ?float => self::rounded($day->getOutdoorTemperatureMin(), 1))),
        ], [
            'interaction' => ['mode' => 'index', 'intersect' => false],
            'plugins' => ['legend' => ['display' => false], 'filler' => ['drawTime' => 'beforeDatasetsDraw']],
            'scales' => [
                'x' => ['grid' => ['display' => false]],
                'y' => ['title' => ['display' => true, 'text' => '°C']],
            ],
        ]);
    }

    /**
     * @param list<?Day>                  $calendar
     * @param list<string>                $labels
     * @param callable(Day, Phase): float $value
     */
    private function barsByPhase(array $calendar, array $labels, callable $value, string $unit): Chart
    {
        $datasets = [];
        foreach ([Phase::Ignition, Phase::Combustion, Phase::Burnout] as $phase) {
            $datasets[] = [
                'label' => $phase->trans($this->translator),
                'backgroundColor' => $phase->color(),
                'borderColor' => self::SURFACE,
                'borderWidth' => 1,
                'borderRadius' => 2,
                'maxBarThickness' => 24,
                'data' => $this->values($calendar, static fn (Day $day): float => $value($day, $phase)),
            ];
        }

        return $this->chart(Chart::TYPE_BAR, $labels, $datasets, [
            'interaction' => ['mode' => 'index', 'intersect' => false],
            'scales' => [
                'x' => ['stacked' => true, 'grid' => ['display' => false]],
                'y' => ['stacked' => true, 'title' => ['display' => true, 'text' => $unit]],
            ],
        ]);
    }

    /**
     * @param list<Delivery> $deliveries
     */
    public function deliveryPrices(array $deliveries): Chart
    {
        $labels = array_map(static fn (Delivery $delivery): string => $delivery->getDate()->format('m/Y'), $deliveries);

        return $this->chart(Chart::TYPE_BAR, $labels, [[
            'label' => $this->translator->trans('chart.price_per_tonne'),
            'backgroundColor' => self::SERIES[0],
            'borderColor' => self::SURFACE,
            'borderWidth' => 1,
            'borderRadius' => 2,
            'maxBarThickness' => 24,
            'data' => array_map(static fn (Delivery $delivery): float => $delivery->getPricePerTonneCents() / 100, $deliveries),
        ]], [
            'plugins' => ['legend' => ['display' => false]],
            'scales' => [
                'x' => ['grid' => ['display' => false]],
                'y' => ['beginAtZero' => true, 'title' => ['display' => true, 'text' => $this->translator->trans('chart.euros_per_tonne')]],
            ],
        ]);
    }

    /**
     * @param list<?Day>   $calendar
     * @param list<string> $labels
     */
    private function startsPerDay(array $calendar, array $labels): Chart
    {
        return $this->chart(Chart::TYPE_LINE, $labels, [
            $this->curve($this->translator->trans('chart.starts'), self::SERIES[0], $calendar, $this->values($calendar, static fn (Day $day): int => $day->getStarts())),
        ], [
            'interaction' => ['mode' => 'index', 'intersect' => false],
            'plugins' => ['legend' => ['display' => false]],
            'scales' => [
                'x' => ['grid' => ['display' => false]],
                'y' => ['beginAtZero' => true, 'title' => ['display' => true, 'text' => $this->translator->trans('chart.starts_per_day')]],
            ],
        ]);
    }

    /**
     * @param list<?Day>   $calendar
     * @param list<string> $labels
     */
    private function combustionPerStart(array $calendar, array $labels): Chart
    {
        return $this->chart(Chart::TYPE_LINE, $labels, [
            $this->curve($this->translator->trans('chart.combustion_per_start'), self::SERIES[0], $calendar, $this->values($calendar, static fn (Day $day): ?float => self::rounded($day->getCombustionPerStart(), 0))),
        ], [
            'interaction' => ['mode' => 'index', 'intersect' => false],
            'plugins' => ['legend' => ['display' => false]],
            'scales' => [
                'x' => ['grid' => ['display' => false]],
                'y' => ['beginAtZero' => true, 'title' => ['display' => true, 'text' => $this->translator->trans('chart.minutes')]],
            ],
        ]);
    }

    /**
     * @param list<Day>                  $days
     * @param callable(Day): ?float      $xValue
     * @param callable(Day): (int|float) $yValue
     */
    private function scatterBeforeAfter(array $days, ?\DateTimeImmutable $lastSettingChange, callable $xValue, callable $yValue, string $xTitle, string $yTitle): Chart
    {
        $before = $this->translator->trans('chart.before_last_setting');
        $since = $this->translator->trans('chart.since_last_setting');
        $series = [$before => [], $since => []];
        foreach ($days as $day) {
            $x = $xValue($day);
            if (!$day->isComplete() || null === $x) {
                continue;
            }
            $key = $lastSettingChange instanceof \DateTimeImmutable && $day->getDate()->format('Y-m-d') > $lastSettingChange->format('Y-m-d') ? $since : $before;
            $series[$key][] = ['x' => $x, 'y' => $yValue($day)];
        }

        $datasets = [];
        foreach (array_keys($series) as $rank => $label) {
            if ([] === $series[$label]) {
                continue;
            }
            $datasets[] = [
                'label' => $label,
                'backgroundColor' => self::SERIES[$rank],
                'borderColor' => self::SURFACE,
                'borderWidth' => 2,
                'pointRadius' => 5,
                'pointHoverRadius' => 7,
                'data' => $series[$label],
            ];
        }

        return $this->chart(Chart::TYPE_SCATTER, [], $datasets, [
            'scales' => [
                'x' => ['title' => ['display' => true, 'text' => $xTitle]],
                'y' => ['beginAtZero' => true, 'title' => ['display' => true, 'text' => $yTitle]],
            ],
        ]);
    }

    /**
     * @param list<string>               $labels
     * @param list<array<string, mixed>> $datasets
     * @param array<string, mixed>       $options
     */
    public function chart(string $type, array $labels, array $datasets, array $options): Chart
    {
        $axis = [
            'ticks' => ['color' => self::INK],
            'title' => ['color' => self::INK],
            'grid' => ['color' => self::GRID],
            'border' => ['color' => self::GRID],
        ];
        $chart = $this->builder->createChart($type);
        $chart->setData(['labels' => $labels, 'datasets' => $datasets]);
        $chart->setOptions(array_replace_recursive([
            'animation' => false,
            'maintainAspectRatio' => false,
            'plugins' => ['legend' => ['position' => 'top', 'align' => 'start', 'labels' => ['color' => self::INK, 'boxWidth' => 12, 'boxHeight' => 12]]],
            'scales' => ['x' => $axis, 'y' => $axis],
        ], $options));

        return $chart;
    }

    /**
     * @param list<Day> $days
     *
     * @return array<string, ?Day>
     */
    private function calendar(array $days): array
    {
        $byDate = Day::indexedByDate($days);
        if ([] === $byDate) {
            return [];
        }
        ksort($byDate);
        $first = array_key_first($byDate);
        $last = array_key_last($byDate);

        $calendar = [];
        $utc = new \DateTimeZone('UTC');
        foreach (new \DatePeriod(new \DateTimeImmutable($first, $utc), new \DateInterval('P1D'), new \DateTimeImmutable($last, $utc), \DatePeriod::INCLUDE_END_DATE) as $date) {
            $calendar[$date->format('Y-m-d')] = $byDate[$date->format('Y-m-d')] ?? null;
        }

        return $calendar;
    }

    /**
     * @param list<?Day>                      $calendar
     * @param callable(Day): (float|int|null) $value
     *
     * @return list<float|int|null>
     */
    private function values(array $calendar, callable $value): array
    {
        return array_map(static fn (?Day $day): float|int|null => $day instanceof Day ? $value($day) : null, $calendar);
    }

    private static function rounded(?float $value, int $precision): ?float
    {
        return null === $value ? null : round($value, $precision);
    }

    /**
     * @param list<?Day>           $calendar
     * @param list<float|int|null> $values
     *
     * @return array<string, mixed>
     */
    private function curve(string $label, string $color, array $calendar, array $values): array
    {
        return [
            'label' => $label,
            'borderColor' => $color,
            'backgroundColor' => $color,
            'borderWidth' => 2,
            'pointRadius' => 4,
            'pointHoverRadius' => 6,
            'pointBorderWidth' => 2,
            'pointBackgroundColor' => array_map(static fn (?Day $day): string => ($day?->isComplete() ?? true) ? $color : self::SURFACE, $calendar),
            'pointBorderColor' => array_map(static fn (?Day $day): string => ($day?->isComplete() ?? true) ? self::SURFACE : $color, $calendar),
            'data' => $values,
        ];
    }

    /**
     * @param list<Minute>             $measurements
     * @param \Closure(Minute): ?float $value
     *
     * @return array<string, mixed>
     */
    private function minuteCurve(string $label, string $color, array $measurements, \Closure $value): array
    {
        return [
            'label' => $label,
            'borderColor' => $color,
            'backgroundColor' => $color,
            'borderWidth' => 2,
            'pointRadius' => 0,
            'pointHoverRadius' => 4,
            'tension' => 0,
            'data' => array_map($value, $measurements),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function minuteOptions(bool $legend = true): array
    {
        return [
            'interaction' => ['mode' => 'index', 'intersect' => false],
            'scales' => [
                'x' => ['ticks' => ['maxTicksLimit' => 13, 'maxRotation' => 0], 'grid' => ['display' => false]],
                'y' => ['title' => ['display' => true, 'text' => '°C']],
            ],
            ...($legend ? [] : ['plugins' => ['legend' => ['display' => false]]]),
        ];
    }
}
