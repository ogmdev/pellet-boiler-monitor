<?php

declare(strict_types=1);

namespace App\Entity;

use App\Analysis\DhwChargeRelation;
use App\Analysis\Phase;
use App\Repository\DhwChargeRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: DhwChargeRepository::class)]
#[ORM\Index(columns: ['started_at'])]
class DhwCharge
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        private \DateTimeImmutable $demandedAt,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        private \DateTimeImmutable $startedAt,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        private \DateTimeImmutable $endedAt,
        #[ORM\Column]
        private int $minutes,
        #[ORM\Column(nullable: true)]
        private ?float $dhwTemperatureStart,
        #[ORM\Column(nullable: true)]
        private ?float $dhwTemperatureEnd,
        #[ORM\Column(nullable: true)]
        private ?float $boilerTemperatureStart,
        #[ORM\Column(nullable: true)]
        private ?float $boilerTemperatureMin,
        #[ORM\Column(length: 12)]
        private string $startPhase,
        #[ORM\Column]
        private int $starts,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDemandedAt(): \DateTimeImmutable
    {
        return $this->demandedAt;
    }

    public function getStartedAt(): \DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function getEndedAt(): \DateTimeImmutable
    {
        return $this->endedAt;
    }

    public function getMinutes(): int
    {
        return $this->minutes;
    }

    public function getDhwTemperatureStart(): ?float
    {
        return $this->dhwTemperatureStart;
    }

    public function getDhwTemperatureEnd(): ?float
    {
        return $this->dhwTemperatureEnd;
    }

    public function getBoilerTemperatureStart(): ?float
    {
        return $this->boilerTemperatureStart;
    }

    public function getBoilerTemperatureMin(): ?float
    {
        return $this->boilerTemperatureMin;
    }

    public function getStartPhase(): Phase
    {
        return Phase::from($this->startPhase);
    }

    public function getStarts(): int
    {
        return $this->starts;
    }

    public function getRelation(): DhwChargeRelation
    {
        return match (true) {
            $this->starts > 0 => DhwChargeRelation::StartCaused,
            $this->getStartPhase()->isRunning() => DhwChargeRelation::DuringCycle,
            default => DhwChargeRelation::WithoutBurner,
        };
    }
}
