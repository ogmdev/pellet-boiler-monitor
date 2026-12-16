<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\DeliveryRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: DeliveryRepository::class)]
#[ORM\Index(columns: ['date'])]
#[ORM\UniqueConstraint(columns: ['date', 'mass_kg', 'price_per_tonne_cents', 'fee_cents'])]
class Delivery
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private int $feeCents = 0;

    #[ORM\Column(nullable: true)]
    private ?int $remainingKg = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $comment = null;

    public function __construct(
        #[ORM\Column(type: Types::DATE_IMMUTABLE)]
        private \DateTimeImmutable $date,
        #[ORM\Column]
        private int $massKg,
        #[ORM\Column]
        private int $pricePerTonneCents,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDate(): \DateTimeImmutable
    {
        return $this->date;
    }

    public function setDate(\DateTimeImmutable $date): static
    {
        $this->date = $date;

        return $this;
    }

    public function getMassKg(): int
    {
        return $this->massKg;
    }

    public function setMassKg(int $massKg): static
    {
        $this->massKg = $massKg;

        return $this;
    }

    public function getPricePerTonneCents(): int
    {
        return $this->pricePerTonneCents;
    }

    public function setPricePerTonneCents(int $pricePerTonneCents): static
    {
        $this->pricePerTonneCents = $pricePerTonneCents;

        return $this;
    }

    public function getFeeCents(): int
    {
        return $this->feeCents;
    }

    public function setFeeCents(int $feeCents): static
    {
        $this->feeCents = $feeCents;

        return $this;
    }

    public function getRemainingKg(): ?int
    {
        return $this->remainingKg;
    }

    public function setRemainingKg(?int $remainingKg): static
    {
        $this->remainingKg = $remainingKg;

        return $this;
    }

    public function getComment(): ?string
    {
        return $this->comment;
    }

    public function setComment(?string $comment): static
    {
        $this->comment = $comment;

        return $this;
    }

    public function getCostCents(): int
    {
        return (int) round($this->massKg * $this->pricePerTonneCents / 1000) + $this->feeCents;
    }
}
