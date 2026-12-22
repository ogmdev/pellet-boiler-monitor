<?php

declare(strict_types=1);

namespace App\Analysis;

final readonly class Minute
{
    public function __construct(
        public \DateTimeImmutable $recordedAt,
        public int $status,
        public ?float $outdoorTemperature = null,
        public ?float $boilerTemperature = null,
        public ?float $flameTemperature = null,
        public ?float $flow1 = null,
        public ?float $flowSetpoint1 = null,
        public ?float $roomSetpoint1 = null,
        public bool $pump1 = false,
        public ?float $flow2 = null,
        public ?float $flowSetpoint2 = null,
        public ?float $roomSetpoint2 = null,
        public bool $pump2 = false,
        public ?float $dhw = null,
        public ?float $dhwSetpoint = null,
        public bool $dhwPump = false,
        public ?float $auger = null,
        public ?float $augerPause = null,
        public ?float $draught = null,
        public ?float $draughtSetpoint = null,
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row, \DateTimeZone $utc): self
    {
        $recordedAt = self::column($row, 'recorded_at');
        if (!\is_string($recordedAt)) {
            throw new \UnexpectedValueException(\sprintf('Ligne de mesure à l\'horodatage invalide : %s.', get_debug_type($recordedAt)));
        }
        $status = self::column($row, 'status');
        if (!is_numeric($status)) {
            throw new \UnexpectedValueException(\sprintf('Ligne de mesure du %s au statut invalide : %s.', $recordedAt, get_debug_type($status)));
        }

        return new self(
            recordedAt: new \DateTimeImmutable($recordedAt, $utc),
            status: (int) $status,
            outdoorTemperature: self::float($row, 'outdoor_temperature'),
            boilerTemperature: self::float($row, 'boiler_temperature'),
            flameTemperature: self::float($row, 'flame_temperature'),
            flow1: self::float($row, 'flow1'),
            flowSetpoint1: self::float($row, 'flow_setpoint1'),
            roomSetpoint1: self::float($row, 'room_setpoint1'),
            pump1: (bool) self::column($row, 'pump1'),
            flow2: self::float($row, 'flow2'),
            flowSetpoint2: self::float($row, 'flow_setpoint2'),
            roomSetpoint2: self::float($row, 'room_setpoint2'),
            pump2: (bool) self::column($row, 'pump2'),
            dhw: self::float($row, 'dhw'),
            dhwSetpoint: self::float($row, 'dhw_setpoint'),
            dhwPump: (bool) self::column($row, 'dhw_pump'),
            auger: self::float($row, 'auger'),
            augerPause: self::float($row, 'auger_pause'),
            draught: self::float($row, 'draught'),
            draughtSetpoint: self::float($row, 'draught_setpoint'),
        );
    }

    /**
     * @param 1|2 $circuit
     */
    public function pump(int $circuit): bool
    {
        return match ($circuit) {
            1 => $this->pump1,
            2 => $this->pump2,
        };
    }

    /**
     * @param 1|2 $circuit
     */
    public function flow(int $circuit): ?float
    {
        return match ($circuit) {
            1 => $this->flow1,
            2 => $this->flow2,
        };
    }

    /**
     * @param 1|2 $circuit
     */
    public function flowSetpoint(int $circuit): ?float
    {
        return match ($circuit) {
            1 => $this->flowSetpoint1,
            2 => $this->flowSetpoint2,
        };
    }

    /**
     * @param 1|2 $circuit
     */
    public function roomSetpoint(int $circuit): ?float
    {
        return match ($circuit) {
            1 => $this->roomSetpoint1,
            2 => $this->roomSetpoint2,
        };
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function float(array $row, string $column): ?float
    {
        $value = self::column($row, $column);

        return is_numeric($value) ? (float) $value : null;
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function column(array $row, string $column): mixed
    {
        return \array_key_exists($column, $row) ? $row[$column] : throw new \UnexpectedValueException(\sprintf('Ligne de mesure sans la colonne %s.', $column));
    }
}
