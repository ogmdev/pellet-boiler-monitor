<?php

declare(strict_types=1);

namespace App\Monitoring;

use App\Repository\SettingChangeRepository;
use App\Touch\BoilerTimezone;
use Symfony\Component\Clock\ClockInterface;

final readonly class SettingChangeCounts
{
    public function __construct(
        private SettingChangeRepository $settingChanges,
        private BoilerTimezone $timezone,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return array<string, int>
     */
    public function perDaySince(\DateTimeImmutable $firstDay): array
    {
        $start = new \DateTimeImmutable($firstDay->format('Y-m-d'), $this->timezone);
        $tomorrow = $this->clock->withTimeZone($this->timezone)->now()->modify('tomorrow');
        $counts = [];
        foreach ($this->settingChanges->between($start, $tomorrow) as $settingChange) {
            $date = $settingChange->getEffectiveAt()->setTimezone($this->timezone)->format('Y-m-d');
            $counts[$date] = ($counts[$date] ?? 0) + 1;
        }

        return $counts;
    }
}
