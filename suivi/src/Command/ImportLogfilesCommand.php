<?php

declare(strict_types=1);

namespace App\Command;

use App\Logfile\LogfileImporter;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Finder\Finder;

#[AsCommand(name: 'app:logfiles:import', description: 'Importe des journaux touch_AAAAMMJJ.csv (fichiers ou dossiers).')]
final readonly class ImportLogfilesCommand
{
    public function __construct(
        private LogfileImporter $importer,
    ) {
    }

    /**
     * @param list<string> $paths
     */
    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'Fichiers ou dossiers à importer')]
        array $paths,
        #[Option(description: 'Réimporte même un fichier déjà importé à l\'identique')]
        bool $force = false,
    ): int {
        $files = [];
        foreach ($paths as $path) {
            if (is_dir($path)) {
                foreach (new Finder()->files()->in($path)->name(LogfileImporter::NAME_PATTERN)->sortByName() as $file) {
                    $files[] = $file->getPathname();
                }
            } elseif (is_file($path)) {
                $files[] = $path;
            } else {
                $io->error(\sprintf('Introuvable : %s', $path));

                return Command::FAILURE;
            }
        }

        if ([] === $files) {
            $io->warning('Aucun journal touch_AAAAMMJJ.csv trouvé.');

            return Command::SUCCESS;
        }

        foreach ($files as $file) {
            $result = $this->importer->import(basename($file), (string) file_get_contents($file), $force);
            $io->writeln(\sprintf('%s : %d lignes%s', $result->name, $result->rows, $result->unchanged ? ', inchangé' : ''));
        }
        $io->success(\sprintf('%d journaux traités.', \count($files)));

        return Command::SUCCESS;
    }
}
