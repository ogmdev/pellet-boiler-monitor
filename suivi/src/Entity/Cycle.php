<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\CycleRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: CycleRepository::class)]
#[ORM\Index(columns: ['started_at'])]
class Cycle
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        private \DateTimeImmutable $startedAt,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        private \DateTimeImmutable $endedAt,
        #[ORM\Column]
        private int $ignitionMinutes,
        #[ORM\Column]
        private int $combustionMinutes,
        #[ORM\Column]
        private int $burnoutMinutes,
        #[ORM\Column(nullable: true)]
        private ?float $boilerTemperatureStart,
        #[ORM\Column(nullable: true)]
        private ?float $boilerTemperatureEnd,
        #[ORM\Column(nullable: true)]
        private ?float $flameTemperatureMax,
        #[ORM\Column(nullable: true)]
        private ?int $starts = null,
        #[ORM\Column(nullable: true)]
        private ?float $combustionDraught = null,
        #[ORM\Column(nullable: true)]
        private ?float $combustionDraughtSetpoint = null,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getStartedAt(): \DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function getEndedAt(): \DateTimeImmutable
    {
        return $this->endedAt;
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

    public function getDuration(): int
    {
        return $this->ignitionMinutes + $this->combustionMinutes + $this->burnoutMinutes;
    }

    public function getBoilerTemperatureStart(): ?float
    {
        return $this->boilerTemperatureStart;
    }

    public function getBoilerTemperatureEnd(): ?float
    {
        return $this->boilerTemperatureEnd;
    }

    public function getFlameTemperatureMax(): ?float
    {
        return $this->flameTemperatureMax;
    }

    public function getStarts(): ?int
    {
        return $this->starts;
    }

    public function getCombustionDraught(): ?float
    {
        return $this->combustionDraught;
    }

    public function getCombustionDraughtSetpoint(): ?float
    {
        return $this->combustionDraughtSetpoint;
    }
}
