<?php

declare(strict_types=1);

namespace App\Command;

use App\Acquisition\Collector;
use App\Monitoring\BoilerClock;
use App\Touch\TouchVariables;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:collect', description: 'Récupère tout de suite les journaux de la chaudière et relève ses compteurs et réglages.')]
final readonly class CollectCommand
{
    public function __construct(
        private Collector $collector,
        private BoilerClock $boilerClock,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        foreach ($this->collector->collectLogfiles() as $result) {
            $io->writeln(\sprintf('%s : %d lignes%s', $result->name, $result->rows, $result->unchanged ? ', inchangé' : ''));
        }

        $reading = $this->collector->takeReading();
        $io->definitionList(
            ...array_map(
                static fn (string $name): array => [$reading->getVariables()[$name]['label'] ?? $name => $reading->display($name) ?? '—'],
                TouchVariables::READING,
            ),
        );

        $delay = $this->boilerClock->logfileDelay();
        if (null !== $delay && $delay >= 0) {
            $io->writeln(\sprintf('Journal écrit jusqu\'à %d min avant le relevé : le Touch l\'écrit en différé.', $delay));
        } elseif (null !== $delay) {
            $io->warning(\sprintf('Dernière mesure datée %d min après le relevé : lignes écrites par une horloge qui avançait, écartées quand le journal reprendra à l\'heure.', -$delay));
        }

        $offset = $this->boilerClock->controllerClockOffset($reading);
        if (null === $offset) {
            $io->warning('Heure de la chaudière illisible.');
        } elseif (BoilerClock::isDrifted($offset)) {
            $io->warning(\sprintf('Horloge de la chaudière en %s : les plannings de chauffage et les mesures sont décalés d\'autant.', BoilerClock::describe($offset)));
        } else {
            $io->writeln(\sprintf('Horloge de la chaudière à l\'heure (%s).', BoilerClock::describe($offset)));
        }

        return Command::SUCCESS;
    }
}
