<?php

declare(strict_types=1);

namespace App\Monitoring;

use App\Entity\Delivery;
use App\Repository\DayRepository;
use App\Repository\DeliveryRepository;
use App\Repository\SiloCheckRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class StockEstimator
{
    private const int DAYS_READ_FOR_THE_RATE = 30;

    public function __construct(
        private DeliveryRepository $deliveries,
        private SiloCheckRepository $siloChecks,
        private DayRepository $days,
        #[Autowire(env: 'TOUCH_TIMEZONE')]
        private string $timezone,
        #[Autowire(env: 'float:PELLET_GRAMS_PER_AUGER_SECOND')]
        private float $gramsPerAugerSecond,
    ) {
    }

    /**
     * @param list<Delivery>|null $deliveries
     */
    public function estimate(?array $deliveries = null): ?PelletStock
    {
        $deliveries ??= $this->deliveries->chronological();
        $siloChecks = $this->siloChecks->chronological();
        $reference = PelletStock::referenceDate($deliveries, $siloChecks);
        if (!$reference instanceof \DateTimeImmutable) {
            return null;
        }
        $today = new \DateTimeImmutable(new \DateTimeImmutable('now', new \DateTimeZone($this->timezone))->format('Y-m-d'));
        $rate = $today->modify(\sprintf('-%d days', self::DAYS_READ_FOR_THE_RATE));
        $since = new \DateTimeImmutable($reference->format('Y-m-d'));

        return PelletStock::from(
            $deliveries,
            $siloChecks,
            $this->days->between(min($since, $rate), $today->modify('+1 day')),
            $today,
            DeliverySummary::from($deliveries)->reference()?->kgPerDay(),
            $this->gramsPerAugerSecond,
        );
    }
}
