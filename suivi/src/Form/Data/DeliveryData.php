<?php

declare(strict_types=1);

namespace App\Form\Data;

use App\Entity\Delivery;
use Symfony\Component\Validator\Constraints as Assert;

final class DeliveryData
{
    #[Assert\NotNull]
    public ?\DateTimeImmutable $date = null;

    #[Assert\NotNull]
    #[Assert\Positive]
    public ?int $massKg = null;

    #[Assert\NotNull]
    #[Assert\PositiveOrZero]
    public ?int $pricePerTonneCents = null;

    #[Assert\PositiveOrZero]
    public ?int $feeCents = 0;

    #[Assert\PositiveOrZero]
    public ?int $remainingKg = null;

    public ?string $comment = null;

    public static function on(\DateTimeImmutable $date): self
    {
        $data = new self();
        $data->date = $date;

        return $data;
    }

    public static function from(Delivery $delivery): self
    {
        $data = new self();
        $data->date = $delivery->getDate();
        $data->massKg = $delivery->getMassKg();
        $data->pricePerTonneCents = $delivery->getPricePerTonneCents();
        $data->feeCents = $delivery->getFeeCents();
        $data->remainingKg = $delivery->getRemainingKg();
        $data->comment = $delivery->getComment();

        return $data;
    }

    public function toDelivery(): Delivery
    {
        return $this->applyTo(new Delivery(...$this->requiredValues()));
    }

    public function applyTo(Delivery $delivery): Delivery
    {
        [$date, $massKg, $pricePerTonneCents] = $this->requiredValues();

        return $delivery
            ->setDate($date)
            ->setMassKg($massKg)
            ->setPricePerTonneCents($pricePerTonneCents)
            ->setFeeCents($this->feeCents ?? 0)
            ->setRemainingKg($this->remainingKg)
            ->setComment($this->comment);
    }

    /**
     * @return array{\DateTimeImmutable, int, int}
     */
    private function requiredValues(): array
    {
        if (!$this->date instanceof \DateTimeImmutable || null === $this->massKg || null === $this->pricePerTonneCents) {
            throw new \LogicException('Livraison incomplète : le formulaire n\'a pas été validé.');
        }

        return [$this->date, $this->massKg, $this->pricePerTonneCents];
    }
}
