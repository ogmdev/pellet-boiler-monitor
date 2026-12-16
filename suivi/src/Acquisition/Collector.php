<?php

declare(strict_types=1);

namespace App\Acquisition;

use App\Entity\Reading;
use App\Entity\SettingChange;
use App\Logfile\ImportResult;
use App\Logfile\LogfileImporter;
use App\Repository\ReadingRepository;
use App\Touch\TouchClient;
use App\Touch\TouchVariables;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Lock\LockFactory;

final readonly class Collector
{
    public const int DAYS_KEPT_BY_THE_TOUCH = 5;

    public function __construct(
        private TouchClient $client,
        private LogfileImporter $importer,
        private ReadingRepository $readings,
        private EntityManagerInterface $entityManager,
        private LockFactory $locks,
        #[Autowire(env: 'TOUCH_TIMEZONE')]
        private string $timezone,
    ) {
    }

    public function takeReading(): Reading
    {
        $lock = $this->locks->createLock('touch');
        $lock->acquire(true);

        try {
            $variables = $this->client->readVariables([...TouchVariables::READING, ...TouchVariables::SETTINGS, TouchVariables::CLOCK]);

            $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
            $previous = $this->readings->latest();
            $reading = Reading::fromVariables($now, $variables);
            $this->entityManager->persist($reading);

            foreach (TouchVariables::SETTINGS as $name) {
                $before = $previous?->display($name);
                $after = $reading->display($name);
                if (null !== $before && '' !== $before && null !== $after && '' !== $after && $before !== $after) {
                    $this->entityManager->persist(SettingChange::fromTouch($now, $name, $reading->getVariables()[$name]['label'], $before, $after));
                }
            }

            $this->entityManager->flush();

            return $reading;
        } finally {
            $lock->release();
        }
    }

    /**
     * @return list<ImportResult>
     */
    public function collectLogfiles(int $days = self::DAYS_KEPT_BY_THE_TOUCH): array
    {
        $lock = $this->locks->createLock('touch');
        $lock->acquire(true);

        try {
            $today = new \DateTimeImmutable('today', new \DateTimeZone($this->timezone));
            $results = [];
            for ($offset = $days - 1; $offset >= 0; --$offset) {
                $name = 'touch_'.$today->modify(\sprintf('-%d days', $offset))->format('Ymd').'.csv';
                $content = $this->client->downloadLogfile($name);
                if (null !== $content) {
                    $results[] = $this->importer->import($name, $content);
                }
            }

            return $results;
        } finally {
            $lock->release();
        }
    }
}
