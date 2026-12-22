<?php

declare(strict_types=1);

namespace App\Logfile;

use App\Analysis\Recalculation;
use App\Entity\ImportedLogfile;
use App\Repository\ImportedLogfileRepository;
use App\Repository\MeasurementRepository;
use App\Touch\BoilerTimezone;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;

final readonly class LogfileImporter
{
    public const string NAME_PATTERN = '/^touch_\d{8}\.csv$/';

    public function __construct(
        private LogfileParser $parser,
        private MeasurementRepository $measurements,
        private ImportedLogfileRepository $files,
        private Recalculation $recalculation,
        private EntityManagerInterface $entityManager,
        private Filesystem $filesystem,
        #[Autowire('%env(resolve:LOGFILES_DIR)%')]
        private string $directory,
        private BoilerTimezone $timezone,
        private ClockInterface $clock,
    ) {
    }

    public function import(string $name, string $content, bool $force = false): ImportResult
    {
        if (1 !== preg_match(self::NAME_PATTERN, $name)) {
            throw new UnreadableLogfileException(\sprintf('Nom de journal inattendu : %s.', $name));
        }

        $hash = hash('sha256', $content);
        $file = $this->files->find($name);
        if (!$force && $file?->getHash() === $hash) {
            return new ImportResult($name, $file->getRowCount(), true);
        }

        $this->filesystem->dumpFile($this->directory.'/'.$name, $content);

        $day = $this->day($name);
        $rows = $this->parser->parse($content, $day);
        [$start, $end] = $this->slot($day, $rows);
        $this->measurements->replace($rows, $start, $end);
        $previous = $this->measurements->lastRecordedBefore($start);
        $this->recalculation->recalculate(min($start->modify('-1 day'), $previous ?? $start), $end->modify('-1 second'));

        $now = $this->clock->withTimeZone('UTC')->now();
        if (null === $file) {
            $this->entityManager->persist(new ImportedLogfile($name, \strlen($content), $hash, \count($rows), $now));
        } else {
            $file->update(\strlen($content), $hash, \count($rows), $now);
        }
        $this->entityManager->flush();

        return new ImportResult($name, \count($rows), false);
    }

    private function day(string $name): \DateTimeImmutable
    {
        $day = \DateTimeImmutable::createFromFormat('!Ymd', substr($name, 6, 8), $this->timezone);
        if (false === $day) {
            throw new UnreadableLogfileException(\sprintf('Nom de journal inattendu : %s.', $name));
        }

        return $day;
    }

    /**
     * @param list<array<string, \DateTimeImmutable|float|int|bool|null>> $rows
     *
     * @return array{\DateTimeImmutable, \DateTimeImmutable}
     */
    private function slot(\DateTimeImmutable $day, array $rows): array
    {
        $utc = new \DateTimeZone('UTC');
        $start = $day->setTimezone($utc);
        $end = $day->modify('+1 day')->setTimezone($utc);

        $last = [] === $rows ? null : array_last($rows)['recorded_at'];
        if ($last instanceof \DateTimeImmutable && $last >= $end) {
            $end = $last->modify('+1 second');
        }

        return [$start, $end];
    }
}
