<?php

declare(strict_types=1);

namespace App\Analysis;

use App\Repository\MeasurementRepository;
use App\Touch\BoilerTimezone;
use Doctrine\ORM\EntityManagerInterface;

final readonly class Recalculation
{
    private const string MARGIN = 'PT3H';

    public function __construct(
        private MeasurementRepository $measurements,
        private CycleRecalculation $cycles,
        private DhwChargeRecalculation $charges,
        private DayRecalculation $days,
        private EntityManagerInterface $entityManager,
        private BoilerTimezone $timezone,
    ) {
    }

    public function recalculate(\DateTimeImmutable $start, \DateTimeImmutable $end): int
    {
        $margin = new \DateInterval(self::MARGIN);
        $day = $start->setTimezone($this->timezone)->setTime(0, 0);
        $last = $end->setTimezone($this->timezone)->setTime(0, 0);
        $count = 0;

        while ($day <= $last) {
            $nextDay = $day->modify('+1 day');
            $window = new DayWindow($day, $nextDay, $this->measurements->between($day->sub($margin), $nextDay->add($margin)));
            $this->cycles->recalculate($window);
            if ($this->days->recalculate($window, $this->charges->recalculate($window))) {
                ++$count;
            }
            $day = $nextDay;
        }

        $this->entityManager->flush();

        return $count;
    }
}
