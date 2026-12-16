<?php

declare(strict_types=1);

namespace App\Monitoring;

use App\Analysis\Recalculation;
use App\Entity\Day;
use App\Entity\SettingChange;
use App\Repository\DayRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class Comparison
{
    public const array INDICATORS = [
        'outdoorTemperature' => ['Température extérieure moyenne', '°C', 1],
        'starts' => ['Démarrages par jour', '', 1],
        'combustionHours' => ['Combustion par jour', 'h', 1],
        'combustionPerStart' => ['Combustion par démarrage', 'min', 0],
        'ignitionAndBurnoutShare' => ['Allumage et fin dans le temps de marche', '%', 0],
        'pumpHours' => ['Pompes des circuits par jour', 'h', 1],
        'startsPerPumpHour' => ['Démarrages par heure de pompes', '', 2],
        'boilerTemperature' => ['Température de chaudière moyenne', '°C', 1],
        'degreeDays' => ['Degrés-jours par jour (base '.Recalculation::DEGREE_HOURS_BASE.' °C)', 'DJ', 1],
        'totalAuger' => ['Vis par jour', 's', 0],
        'ignitionAuger' => ['Vis à l\'allumage par jour', 's', 0],
        'ignitionAugerShare' => ['Part de l\'allumage dans la vis', '%', 0],
        'ignitionAugerPerStart' => ['Vis d\'allumage par démarrage', 's', 0],
        'combustionAugerPerStart' => ['Vis de combustion par démarrage', 's', 0],
        'augerPerDegreeDay' => ['Vis par degré-jour', 's/DJ', 0],
        'dhwCharges' => ['Charges d\'eau chaude par jour', '', 1],
        'dhwPumpMinutes' => ['Pompe d\'eau chaude par jour', 'min', 0],
        'dhwStarts' => ['Démarrages dus à l\'eau chaude par jour', '', 1],
    ];

    public function __construct(
        private DayRepository $days,
        #[Autowire(env: 'TOUCH_TIMEZONE')]
        private string $timezone,
    ) {
    }

    /**
     * @return array{before: array{days: int, values: array<string, ?float>}, after: array{days: int, values: array<string, ?float>}}
     */
    public function around(SettingChange $settingChange, int $dayCount): array
    {
        $date = $settingChange->getEffectiveAt()->setTimezone(new \DateTimeZone($this->timezone));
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
