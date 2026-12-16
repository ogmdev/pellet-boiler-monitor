<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\SiloCheckRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: SiloCheckRepository::class)]
#[ORM\Index(columns: ['date'])]
class SiloCheck
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\Column(type: Types::DATE_IMMUTABLE)]
        private \DateTimeImmutable $date,
        #[ORM\Column]
        private int $remainingKg,
        #[ORM\Column(type: Types::TEXT, nullable: true)]
        private ?string $comment = null,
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

    public function getRemainingKg(): int
    {
        return $this->remainingKg;
    }

    public function getComment(): ?string
    {
        return $this->comment;
    }
}
