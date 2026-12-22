<?php

declare(strict_types=1);

namespace App\Acquisition;

use App\Entity\Reading;
use App\Entity\SettingChange;
use App\Logfile\ImportResult;
use App\Logfile\LogfileImporter;
use App\Repository\ReadingRepository;
use App\Touch\BoilerTimezone;
use App\Touch\TouchClient;
use App\Touch\TouchLabels;
use App\Touch\TouchLock;
use App\Touch\TouchVariables;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

final readonly class Collector
{
    public const int DAYS_KEPT_BY_THE_TOUCH = 5;

    public function __construct(
        private TouchClient $client,
        private LogfileImporter $importer,
        private ReadingRepository $readings,
        private EntityManagerInterface $entityManager,
        private TouchLock $touchLock,
        private BoilerTimezone $timezone,
        private ClockInterface $clock,
        private TouchLabels $touchLabels,
    ) {
    }

    public function takeReading(): Reading
    {
        return $this->touchLock->waitThenRun(function (): Reading {
            $variables = $this->client->readVariables([...TouchVariables::READING, ...TouchVariables::SETTINGS, TouchVariables::CLOCK]);

            $now = $this->clock->withTimeZone('UTC')->now();
            $previous = $this->readings->latest();
            $reading = Reading::fromVariables($now, $variables);
            $this->entityManager->persist($reading);

            foreach (TouchVariables::SETTINGS as $name) {
                $before = $previous?->variable($name);
                $after = $reading->variable($name);
                if (true === $before?->wasRead() && true === $after?->wasRead() && $before->value !== $after->value) {
                    $this->entityManager->persist(SettingChange::fromTouch($now, $name, $this->touchLabels->label($name), $before->display(), $after->display()));
                }
            }

            $this->entityManager->flush();

            return $reading;
        });
    }

    /**
     * @return list<ImportResult>
     */
    public function collectLogfiles(int $days = self::DAYS_KEPT_BY_THE_TOUCH): array
    {
        return $this->touchLock->waitThenRun(function () use ($days): array {
            $today = $this->clock->withTimeZone($this->timezone)->now()->setTime(0, 0);
            $results = [];
            for ($offset = $days - 1; $offset >= 0; --$offset) {
                $name = 'touch_'.$today->modify(\sprintf('-%d days', $offset))->format('Ymd').'.csv';
                $content = $this->client->downloadLogfile($name);
                if (null !== $content) {
                    $results[] = $this->importer->import($name, $content);
                }
            }

            return $results;
        });
    }
}
