<?php

declare(strict_types=1);

namespace App\Analysis;

use App\Entity\DhwCharge;
use App\Repository\DhwChargeRepository;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DhwChargeRecalculation
{
    public function __construct(
        private DhwChargeRepository $charges,
        private DhwChargeDetector $detector,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @return list<DhwCharge>
     */
    public function recalculate(DayWindow $window): array
    {
        $this->charges->deleteStartedBetween($window->start, $window->end);
        $charges = $this->detector->detect($window->measurementsWithMargin);
        foreach ($charges as $charge) {
            if ($window->contains($charge->getStartedAt())) {
                $this->entityManager->persist($charge);
            }
        }

        return $charges;
    }
}
