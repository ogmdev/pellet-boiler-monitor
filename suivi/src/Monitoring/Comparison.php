<?php

declare(strict_types=1);

namespace App\Monitoring;

use App\Analysis\DaySummary;
use App\Entity\Day;
use App\Entity\SettingChange;
use App\Repository\DayRepository;
use App\Touch\BoilerTimezone;
use Symfony\Component\Translation\TranslatableMessage;

use function Symfony\Component\Translation\t;

final readonly class Comparison
{
    public function __construct(
        private DayRepository $days,
        private BoilerTimezone $timezone,
    ) {
    }

    /**
     * @return array<string, array{TranslatableMessage, ?TranslatableMessage, int}>
     */
    public static function indicators(): array
    {
        return [
            'outdoorTemperature' => [t('comparison.outdoor_temperature'), t('unit.celsius'), 1],
            'starts' => [t('comparison.starts'), null, 1],
            'combustionHours' => [t('comparison.combustion_hours'), t('unit.hours'), 1],
            'combustionPerStart' => [t('comparison.combustion_per_start'), t('unit.minutes'), 0],
            'ignitionAndBurnoutShare' => [t('comparison.ignition_and_burnout_share'), t('unit.percent'), 0],
            'pumpHours' => [t('comparison.pump_hours'), t('unit.hours'), 1],
            'startsPerPumpHour' => [t('comparison.starts_per_pump_hour'), null, 2],
            'boilerTemperature' => [t('comparison.boiler_temperature'), t('unit.celsius'), 1],
            'degreeDays' => [t('comparison.degree_days', ['base' => DaySummary::DEGREE_HOURS_BASE]), t('unit.degree_days'), 1],
            'totalAuger' => [t('comparison.total_auger'), t('unit.seconds'), 0],
            'ignitionAuger' => [t('comparison.ignition_auger'), t('unit.seconds'), 0],
            'ignitionAugerShare' => [t('comparison.ignition_auger_share'), t('unit.percent'), 0],
            'ignitionAugerPerStart' => [t('comparison.ignition_auger_per_start'), t('unit.seconds'), 0],
            'combustionAugerPerStart' => [t('comparison.combustion_auger_per_start'), t('unit.seconds'), 0],
            'augerPerDegreeDay' => [t('comparison.auger_per_degree_day'), t('unit.seconds_per_degree_day'), 0],
            'dhwCharges' => [t('comparison.dhw_charges'), null, 1],
            'dhwPumpMinutes' => [t('comparison.dhw_pump_minutes'), t('unit.minutes'), 0],
            'dhwStarts' => [t('comparison.dhw_starts'), null, 1],
        ];
    }

    /**
     * @return array{before: array{days: int, values: array<string, ?float>}, after: array{days: int, values: array<string, ?float>}}
     */
    public function around(SettingChange $settingChange, int $dayCount): array
    {
        $date = $settingChange->getEffectiveAt()->setTimezone($this->timezone);
        $changeDay = new \DateTimeImmutable($date->format('Y-m-d'));
        $before = array_filter($this->days->between($changeDay->modify(\sprintf('-%d days', $dayCount)), $changeDay), static fn (Day $day): bool => $day->isComplete());
        $after = array_filter($this->days->between($changeDay->modify('+1 day'), $changeDay->modify(\sprintf('+%d days', $dayCount + 1))), static fn (Day $day): bool => $day->isComplete());

        return ['before' => $this->averages(array_values($before)), 'after' => $this->averages(array_values($after))];
    }

    /**
     * @param list<Day>                       $days
     * @param \Closure(Day): (float|int|null) $value
     */
    private function average(array $days, \Closure $value): ?float
    {
        $values = array_values(array_filter(array_map($value, $days), static fn (float|int|null $v): bool => null !== $v));

        return [] === $values ? null : array_sum($values) / \count($values);
    }

    /**
     * @param list<Day> $days
     *
     * @return array{days: int, values: array<string, ?float>}
     */
    private function averages(array $days): array
    {
        $sum = static fn (array $list, callable $value): float => array_sum(array_map($value, $list));
        $ratio = static fn (float $numerator, float $denominator): ?float => $denominator > 0 ? $numerator / $denominator : null;
        $auger = $sum($days, static fn (Day $j): float => $j->getTotalAuger());
        $ignitionAuger = $sum($days, static fn (Day $j): float => $j->getIgnitionAuger());
        $starts = $sum($days, static fn (Day $j): float => $j->getStarts());
        $pumpMinutes = $sum($days, static fn (Day $j): float => $j->getCircuitPumpMinutes());
        $withDegreeDays = array_filter($days, static fn (Day $j): bool => null !== $j->getDegreeDays());
        $degreeDays = $sum($withDegreeDays, static fn (Day $j): float => (float) $j->getDegreeDays());
        $ignitionShare = $ratio($ignitionAuger, $auger);

        return [
            'days' => \count($days),
            'values' => [
                'outdoorTemperature' => $this->average($days, static fn (Day $j): ?float => $j->getOutdoorTemperatureAverage()),
                'starts' => $this->average($days, static fn (Day $j): float => $j->getStarts()),
                'combustionHours' => $this->average($days, static fn (Day $j): float => $j->getCombustionMinutes() / 60),
                'combustionPerStart' => $this->average($days, static fn (Day $j): ?float => $j->getCombustionPerStart()),
                'ignitionAndBurnoutShare' => $this->average($days, static fn (Day $j): ?float => null === $j->getIgnitionAndBurnoutShare() ? null : 100 * $j->getIgnitionAndBurnoutShare()),
                'pumpHours' => $this->average($days, static fn (Day $j): float => $j->getCircuitPumpMinutes() / 60),
                'startsPerPumpHour' => $pumpMinutes < Day::MINIMUM_PUMP_MINUTES * \count($days) ? null : $ratio($starts, $pumpMinutes / 60),
                'boilerTemperature' => $this->average($days, static fn (Day $j): ?float => $j->getBoilerTemperatureAverage()),
                'degreeDays' => $this->average($days, static fn (Day $j): ?float => $j->getDegreeDays()),
                'totalAuger' => $this->average($days, static fn (Day $j): float => $j->getTotalAuger()),
                'ignitionAuger' => $this->average($days, static fn (Day $j): float => $j->getIgnitionAuger()),
                'ignitionAugerShare' => null === $ignitionShare ? null : 100 * $ignitionShare,
                'ignitionAugerPerStart' => $ratio($ignitionAuger, $starts),
                'combustionAugerPerStart' => $ratio($sum($days, static fn (Day $j): float => $j->getCombustionAuger()), $starts),
                'dhwCharges' => $this->average($days, static fn (Day $j): ?int => $j->getDhwCharges()),
                'dhwPumpMinutes' => $this->average($days, static fn (Day $j): float => $j->getDhwPumpMinutes()),
                'dhwStarts' => $this->average($days, static fn (Day $j): ?int => $j->getDhwStarts()),
                'augerPerDegreeDay' => $degreeDays < Day::MINIMUM_DEGREE_DAYS * \count($withDegreeDays) ? null : $ratio($sum($withDegreeDays, static fn (Day $j): float => $j->getTotalAuger()), $degreeDays),
            ],
        ];
    }
}
