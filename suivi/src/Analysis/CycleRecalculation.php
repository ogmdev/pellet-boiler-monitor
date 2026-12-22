<?php

declare(strict_types=1);

namespace App\Analysis;

use App\Repository\CycleRepository;
use Doctrine\ORM\EntityManagerInterface;

final readonly class CycleRecalculation
{
    public function __construct(
        private CycleRepository $cycles,
        private CycleDetector $detector,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function recalculate(DayWindow $window): void
    {
        $this->cycles->deleteStartedBetween($window->start, $window->end);
        foreach ($this->detector->detect($window->measurementsWithMargin) as $cycle) {
            if ($window->contains($cycle->getStartedAt())) {
                $this->entityManager->persist($cycle);
            }
        }
    }
}
