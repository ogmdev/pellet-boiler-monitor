<?php

declare(strict_types=1);

namespace App\Monitoring;

use App\Entity\Delivery;

final readonly class DailyDeliveries
{
    private function __construct(
        public \DateTimeImmutable $date,
        public int $massKg,
        public int $costCents,
        public ?int $remainingKg,
    ) {
    }

    /**
     * @param list<Delivery> $deliveries
     *
     * @return list<self>
     */
    public static function perDay(array $deliveries): array
    {
        $days = [];
        foreach ($deliveries as $delivery) {
            $key = $delivery->getDate()->format('Y-m-d');
            $days[$key] = isset($days[$key]) ? $days[$key]->with($delivery) : self::from($delivery);
        }

        return array_values($days);
    }

    public static function from(Delivery $delivery): self
    {
        return new self($delivery->getDate(), $delivery->getMassKg(), $delivery->getCostCents(), $delivery->getRemainingKg());
    }

    public function with(Delivery $delivery): self
    {
        $remainders = array_filter([$this->remainingKg, $delivery->getRemainingKg()], static fn (?int $remaining): bool => null !== $remaining);

        return new self(
            $this->date,
            $this->massKg + $delivery->getMassKg(),
            $this->costCents + $delivery->getCostCents(),
            [] === $remainders ? null : min($remainders),
        );
    }
}
