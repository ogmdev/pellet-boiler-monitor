<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\MeasurementRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: MeasurementRepository::class, readOnly: true)]
class Measurement
{
    public const array COLUMNS = [
        'recorded_at',
        'status',
        'outdoor_temperature',
        'boiler_temperature',
        'boiler_setpoint',
        'burner_demand',
        'flame_temperature',
        'flame_setpoint',
        'flow1',
        'flow_setpoint1',
        'room_setpoint1',
        'pump1',
        'flow2',
        'flow_setpoint2',
        'room_setpoint2',
        'pump2',
        'dhw',
        'dhw_setpoint',
        'dhw_pump',
        'charge_pump',
        'auger',
        'auger_pause',
        'fan',
        'extractor',
        'draught',
        'draught_setpoint',
        'suction',
        'igniter',
    ];

    #[ORM\Id]
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $recordedAt;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $status;

    #[ORM\Column(nullable: true)]
    private ?float $outdoorTemperature = null;

    #[ORM\Column(nullable: true)]
    private ?float $boilerTemperature = null;

    #[ORM\Column(nullable: true)]
    private ?float $boilerSetpoint = null;

    #[ORM\Column]
    private bool $burnerDemand = false;

    #[ORM\Column(nullable: true)]
    private ?float $flameTemperature = null;

    #[ORM\Column(nullable: true)]
    private ?float $flameSetpoint = null;

    #[ORM\Column(nullable: true)]
    private ?float $flow1 = null;

    #[ORM\Column(nullable: true)]
    private ?float $flowSetpoint1 = null;

    #[ORM\Column(nullable: true)]
    private ?float $roomSetpoint1 = null;

    #[ORM\Column]
    private bool $pump1 = false;

    #[ORM\Column(nullable: true)]
    private ?float $flow2 = null;

    #[ORM\Column(nullable: true)]
    private ?float $flowSetpoint2 = null;

    #[ORM\Column(nullable: true)]
    private ?float $roomSetpoint2 = null;

    #[ORM\Column]
    private bool $pump2 = false;

    #[ORM\Column(nullable: true)]
    private ?float $dhw = null;

    #[ORM\Column(nullable: true)]
    private ?float $dhwSetpoint = null;

    #[ORM\Column]
    private bool $dhwPump = false;

    #[ORM\Column]
    private bool $chargePump = false;

    #[ORM\Column(nullable: true)]
    private ?float $auger = null;

    #[ORM\Column(nullable: true)]
    private ?float $augerPause = null;

    #[ORM\Column(nullable: true)]
    private ?float $fan = null;

    #[ORM\Column(nullable: true)]
    private ?float $extractor = null;

    #[ORM\Column(nullable: true)]
    private ?float $draught = null;

    #[ORM\Column(nullable: true)]
    private ?float $draughtSetpoint = null;

    #[ORM\Column]
    private bool $suction = false;

    #[ORM\Column]
    private bool $igniter = false;

    public function getRecordedAt(): \DateTimeImmutable
    {
        return $this->recordedAt;
    }

    public function getStatus(): int
    {
        return $this->status;
    }
}
