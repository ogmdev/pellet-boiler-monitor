<?php

declare(strict_types=1);

namespace App\Command;

use App\Analysis\Recalculation;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:recalculate', description: 'Recalcule les cycles et les bilans journaliers de toutes les mesures.')]
final readonly class RecalculateCommand
{
    public function __construct(
        private Recalculation $recalculation,
        private Connection $connection,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $limits = $this->connection->fetchAssociative('SELECT MIN(recorded_at) AS oldest, MAX(recorded_at) AS newest FROM measurement');
        if (false === $limits || !\is_string($limits['oldest']) || !\is_string($limits['newest'])) {
            $io->warning('Aucune mesure.');

            return Command::SUCCESS;
        }

        $utc = new \DateTimeZone('UTC');
        $days = $this->recalculation->recalculate(new \DateTimeImmutable($limits['oldest'], $utc), new \DateTimeImmutable($limits['newest'], $utc));
        $io->success(\sprintf('%d jours recalculés.', $days));

        return Command::SUCCESS;
    }
}
