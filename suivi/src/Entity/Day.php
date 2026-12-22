<?php

declare(strict_types=1);

namespace App\Entity;

use App\Analysis\CircuitSummary;
use App\Analysis\DailySchedule;
use App\Analysis\DaySummary;
use App\Analysis\Gap;
use App\Analysis\Slot;
use App\Repository\DayRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: DayRepository::class)]
class Day
{
    public const int FULL_DAY_MINUTES = 1380;
    public const float MINIMUM_DEGREE_DAYS = 1.0;
    public const int MINIMUM_PUMP_MINUTES = 60;

    #[ORM\Id]
    #[ORM\Column(length: 10)]
    private string $date;

    #[ORM\Column]
    private int $minutes = 0;

    #[ORM\Column(nullable: true)]
    private ?float $outdoorTemperatureAverage = null;

    #[ORM\Column(nullable: true)]
    private ?float $outdoorTemperatureMin = null;

    #[ORM\Column(nullable: true)]
    private ?float $outdoorTemperatureMax = null;

    #[ORM\Column(nullable: true)]
    private ?float $boilerTemperatureAverage = null;

    #[ORM\Column]
    private int $starts = 0;

    #[ORM\Column]
    private int $ignitionMinutes = 0;

    #[ORM\Column]
    private int $combustionMinutes = 0;

    #[ORM\Column]
    private int $burnoutMinutes = 0;

    #[ORM\Column]
    private int $circuitPumpMinutes = 0;

    #[ORM\Column]
    private int $dhwPumpMinutes = 0;

    #[ORM\Column(options: ['default' => 0])]
    private float $totalAuger = 0.0;

    #[ORM\Column(options: ['default' => 0])]
    private float $ignitionAuger = 0.0;

    #[ORM\Column(options: ['default' => 0])]
    private float $combustionAuger = 0.0;

    #[ORM\Column(options: ['default' => 0])]
    private float $burnoutAuger = 0.0;

    #[ORM\Column(nullable: true)]
    private ?float $degreeHours = null;

    #[ORM\Column(nullable: true)]
    private ?int $dhwCharges = null;

    #[ORM\Column(nullable: true)]
    private ?int $dhwStarts = null;

    #[ORM\Column(nullable: true)]
    private ?float $dhwTemperatureMin = null;

    #[ORM\Column(nullable: true)]
    private ?float $dhwTemperatureMax = null;

    #[ORM\Column(nullable: true)]
    private ?float $combustionDraught = null;

    #[ORM\Column(nullable: true)]
    private ?float $combustionDraughtSetpoint = null;

    /**
     * @var array<int, array{pumpMinutes: int, averageSetpoint: ?float, averageFlow: ?float, averageDeviation: ?float, onTargetShare: ?float, boundedMinutes: int, minutesAtMinimum: ?int, minutesAtMaximum: ?int}>|null
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $circuits = null;

    /**
     * @var array<string, array{low: float, slots: list<array{start: string, end: string, setpoint: float}>}>|null
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $slots = null;

    /**
     * @var list<array{start: string, end: string, minutes: int}>|null
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $gaps = null;

    public function __construct(\DateTimeImmutable $date)
    {
        $this->date = $date->format('Y-m-d');
    }

    /**
     * @param list<self> $days
     *
     * @return array<string, self>
     */
    public static function indexedByDate(array $days): array
    {
        return array_combine(array_map(static fn (self $day): string => $day->date, $days), $days);
    }

    public function update(DaySummary $summary): void
    {
        $this->minutes = $summary->minutes;
        $this->outdoorTemperatureAverage = $summary->outdoorTemperatureAverage;
        $this->outdoorTemperatureMin = $summary->outdoorTemperatureMin;
        $this->outdoorTemperatureMax = $summary->outdoorTemperatureMax;
        $this->boilerTemperatureAverage = $summary->boilerTemperatureAverage;
        $this->starts = $summary->starts;
        $this->ignitionMinutes = $summary->ignitionMinutes;
        $this->combustionMinutes = $summary->combustionMinutes;
        $this->burnoutMinutes = $summary->burnoutMinutes;
        $this->circuitPumpMinutes = $summary->circuitPumpMinutes;
        $this->dhwPumpMinutes = $summary->dhwPumpMinutes;
        $this->totalAuger = $summary->totalAuger;
        $this->ignitionAuger = $summary->ignitionAuger;
        $this->combustionAuger = $summary->combustionAuger;
        $this->burnoutAuger = $summary->burnoutAuger;
        $this->degreeHours = $summary->degreeHours;
        $this->dhwCharges = $summary->dhwCharges;
        $this->dhwStarts = $summary->dhwStarts;
        $this->dhwTemperatureMin = $summary->dhwTemperatureMin;
        $this->dhwTemperatureMax = $summary->dhwTemperatureMax;
        $this->combustionDraught = $summary->combustionDraught;
        $this->combustionDraughtSetpoint = $summary->combustionDraughtSetpoint;
    }

    /**
     * @param array<int, CircuitSummary>   $circuits
     * @param array<string, DailySchedule> $schedules
     * @param list<Gap>                    $gaps
     */
    public function updateDetails(array $circuits, array $schedules, array $gaps): void
    {
        $this->circuits = array_map(static fn (CircuitSummary $circuit): array => (array) $circuit, $circuits);
        $this->slots = array_map(
            static fn (DailySchedule $schedule): array => ['low' => $schedule->low, 'slots' => array_map(static fn (Slot $slot): array => (array) $slot, $schedule->slots)],
            $schedules,
        );
        $this->gaps = array_map(static fn (Gap $gap): array => (array) $gap, $gaps);
    }

    public function getDate(): \DateTimeImmutable
    {
        return new \DateTimeImmutable($this->date);
    }

    public function getMinutes(): int
    {
        return $this->minutes;
    }

    public function isComplete(): bool
    {
        return $this->minutes >= self::FULL_DAY_MINUTES;
    }

    public function getOutdoorTemperatureAverage(): ?float
    {
        return $this->outdoorTemperatureAverage;
    }

    public function getOutdoorTemperatureMin(): ?float
    {
        return $this->outdoorTemperatureMin;
    }

    public function getOutdoorTemperatureMax(): ?float
    {
        return $this->outdoorTemperatureMax;
    }

    public function getBoilerTemperatureAverage(): ?float
    {
        return $this->boilerTemperatureAverage;
    }

    public function getStarts(): int
    {
        return $this->starts;
    }

    public function getIgnitionMinutes(): int
    {
        return $this->ignitionMinutes;
    }

    public function getCombustionMinutes(): int
    {
        return $this->combustionMinutes;
    }

    public function getBurnoutMinutes(): int
    {
        return $this->burnoutMinutes;
    }

    public function getRunningMinutes(): int
    {
        return $this->ignitionMinutes + $this->combustionMinutes + $this->burnoutMinutes;
    }

    public function getIgnitionAndBurnoutShare(): ?float
    {
        $running = $this->getRunningMinutes();

        return 0 === $running ? null : ($this->ignitionMinutes + $this->burnoutMinutes) / $running;
    }

    public function getCombustionPerStart(): ?float
    {
        return 0 === $this->starts ? null : $this->combustionMinutes / $this->starts;
    }

    public function getCircuitPumpMinutes(): int
    {
        return $this->circuitPumpMinutes;
    }

    public function getStartsPerPumpHour(): ?float
    {
        return $this->circuitPumpMinutes < self::MINIMUM_PUMP_MINUTES ? null : 60 * $this->starts / $this->circuitPumpMinutes;
    }

    public function getDhwPumpMinutes(): int
    {
        return $this->dhwPumpMinutes;
    }

    public function getTotalAuger(): float
    {
        return $this->totalAuger;
    }

    public function getIgnitionAuger(): float
    {
        return $this->ignitionAuger;
    }

    public function getCombustionAuger(): float
    {
        return $this->combustionAuger;
    }

    public function getBurnoutAuger(): float
    {
        return $this->burnoutAuger;
    }

    public function getIgnitionAugerShare(): ?float
    {
        return $this->totalAuger > 0 ? $this->ignitionAuger / $this->totalAuger : null;
    }

    public function getIgnitionAugerPerStart(): ?float
    {
        return 0 === $this->starts ? null : $this->ignitionAuger / $this->starts;
    }

    public function getCombustionAugerPerStart(): ?float
    {
        return 0 === $this->starts ? null : $this->combustionAuger / $this->starts;
    }

    public function getDegreeHours(): ?float
    {
        return $this->degreeHours;
    }

    public function getDegreeDays(): ?float
    {
        return null === $this->degreeHours ? null : $this->degreeHours / 24;
    }

    public function getAugerPerDegreeDay(): ?float
    {
        $degreeDays = $this->getDegreeDays();

        return null === $degreeDays || $degreeDays < self::MINIMUM_DEGREE_DAYS ? null : $this->totalAuger / $degreeDays;
    }

    public function getDhwCharges(): ?int
    {
        return $this->dhwCharges;
    }

    public function getDhwStarts(): ?int
    {
        return $this->dhwStarts;
    }

    public function getDhwTemperatureMin(): ?float
    {
        return $this->dhwTemperatureMin;
    }

    public function getDhwTemperatureMax(): ?float
    {
        return $this->dhwTemperatureMax;
    }

    public function reachedDhwTemperature(float $temperature): bool
    {
        return null !== $this->dhwTemperatureMax && $this->dhwTemperatureMax >= $temperature;
    }

    public function getCombustionDraught(): ?float
    {
        return $this->combustionDraught;
    }

    public function getCombustionDraughtSetpoint(): ?float
    {
        return $this->combustionDraughtSetpoint;
    }

    public function circuit(int $number): ?CircuitSummary
    {
        return isset($this->circuits[$number]) ? new CircuitSummary(...$this->circuits[$number]) : null;
    }

    public function slot(string $series): ?DailySchedule
    {
        $schedule = $this->slots[$series] ?? null;

        return null === $schedule ? null : new DailySchedule($schedule['low'], array_map(static fn (array $slot): Slot => new Slot(...$slot), $schedule['slots']));
    }

    /**
     * @return list<Gap>
     */
    public function getGaps(): array
    {
        return array_map(static fn (array $gap): Gap => new Gap(...$gap), $this->gaps ?? []);
    }
}
