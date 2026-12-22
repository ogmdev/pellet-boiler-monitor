<?php

declare(strict_types=1);

defined('CASTOR_USE_CHDIR') || define('CASTOR_USE_CHDIR', true);

use Castor\Attribute\AsArgument;
use Castor\Attribute\AsContext;
use Castor\Attribute\AsOption;
use Castor\Attribute\AsRawTokens;
use Castor\Attribute\AsTask;
use Castor\Context;
use Ogmdev\CastorDevtools\Checkout;
use Ogmdev\CastorDevtools\CommandFailedException;
use Ogmdev\CastorDevtools\Composer as ComposerTool;
use Ogmdev\CastorDevtools\CurrentCheckout;
use Ogmdev\CastorDevtools\CurrentProject;
use Ogmdev\CastorDevtools\DockerCompose;
use Ogmdev\CastorDevtools\Doctor;
use Ogmdev\CastorDevtools\PhpStan;
use Ogmdev\CastorDevtools\Project;
use Ogmdev\CastorDevtools\Rector;
use Ogmdev\CastorDevtools\SymfonyApp;
use Ogmdev\CastorDevtools\SymfonyQualityPreset;
use Ogmdev\CastorDevtools\Tasks;

use function Castor\import;

CurrentCheckout::use(Checkout::main(__DIR__));
CurrentProject::use(new Project(
    name: 'chauffage',
    domain: 'chauffage.localhost',
    subdomains: ['app'],
    viteSubdomain: null,
    phpstanCommands: [
        ['vendor/bin/phpstan', 'analyse', '--no-progress', '--memory-limit=1G'],
        ['vendor/bin/phpstan', 'analyse', '--no-progress', '--memory-limit=1G', '--configuration=phpstan.tests.dist.neon'],
    ],
    rectorAnalysedPaths: require __DIR__.'/rector-paths.php',
    worktreeClonedDirectories: ['vendor', 'assets/vendor'],
    worktreeCopiedFiles: ['.env.local'],
    guideSections: [
        'Docker' => [
            './castor docker:start',
            './castor docker:stop',
            './castor docker:status',
            './castor docker:logs --follow',
        ],
        'Environnement' => [
            './castor env:tls',
            './castor env:urls',
            './castor dev:doctor',
        ],
        'Symfony' => [
            './castor symfony:console debug:router',
            './castor symfony:cache-clear',
            './castor symfony:shell',
        ],
        'Données' => [
            './castor db:migrate',
            './castor data:import',
            './castor data:recalculate',
            './castor data:collect',
        ],
        'Qualité' => [
            './castor test:run',
            './castor quality:check',
            './castor quality:fix',
        ],
        'Composer' => [
            './castor composer:install',
            './castor composer:update',
        ],
    ],
    tasks: new Tasks(executable: './castor', descriptions: Tasks::FrenchDescriptions),
    containerRoot: '/app',
));

import('composer://ogmdev/castor-devtools', file: 'tasks/standard.php');
import('composer://ogmdev/castor-devtools', file: 'tasks/symfony-quality.php');

#[AsContext(default: true)]
function behind_local_ingress(): Context
{
    return new Context(environment: ['COMPOSE_FILE' => 'compose.yaml:compose.ingress.yaml']);
}

#[AsTask(name: 'dev:doctor', description: "Diagnostique l'environnement local : sous-domaines, certificats, Docker, ingress et vhosts.")]
function doctor(): int
{
    return (new Doctor())->run();
}

/**
 * @param list<string> $arguments
 */
#[AsTask(name: 'symfony:console', description: 'Lance une commande bin/console dans le conteneur PHP.')]
function console(#[AsRawTokens] array $arguments = []): void
{
    (new SymfonyApp())->runConsoleCommand($arguments);
}

#[AsTask(name: 'symfony:cache-clear', description: 'Vide le cache Symfony.')]
function cache_clear(): void
{
    (new SymfonyApp())->clearCache();
}

#[AsTask(name: 'symfony:shell', description: 'Ouvre un shell dans le conteneur PHP.')]
function shell(): void
{
    (new SymfonyApp())->openPhpShell();
}

#[AsTask(name: 'db:migrate', description: 'Applique les migrations Doctrine.')]
function db_migrate(): void
{
    (new SymfonyApp())->runConsoleCommand(['doctrine:migrations:migrate', '--no-interaction']);
}

#[AsTask(name: 'data:import', description: 'Importe des journaux touch_AAAAMMJJ.csv (fichiers ou dossiers) ; --force pour réimporter.')]
function data_import(
    #[AsArgument(description: 'Fichier ou dossier de journaux')]
    string $path = 'data/import',
    #[AsOption(description: 'Réimporte même un fichier déjà importé à l\'identique')]
    bool $force = false,
): void {
    (new SymfonyApp())->runConsoleCommand(array_merge(['app:logfiles:import', $path, '--no-debug'], $force ? ['--force'] : []));
}

#[AsTask(name: 'data:recalculate', description: 'Recalcule les cycles et les bilans journaliers de toutes les mesures.')]
function data_recalculate(): void
{
    (new SymfonyApp())->runConsoleCommand(['app:recalculate', '--no-debug']);
}

#[AsTask(name: 'data:collect', description: 'Interroge la chaudière tout de suite : journaux, compteurs et réglages (depuis le LAN seulement).')]
function data_collect(): void
{
    (new SymfonyApp())->runConsoleCommand(['app:collect', '--no-debug']);
}

/**
 * @param list<string> $arguments
 */
#[AsTask(name: 'test:run', description: 'Lance la suite PHPUnit dans le conteneur PHP.')]
function test(#[AsRawTokens] array $arguments = []): void
{
    (new SymfonyApp())->runTests($arguments);
}

/**
 * @param list<string> $arguments
 */
#[AsTask(name: 'quality:phpstan', description: 'Construit le conteneur Symfony de dev puis lance PHPStan dans le conteneur PHP.')]
function phpstan(#[AsRawTokens] array $arguments = []): int
{
    $docker = new DockerCompose();

    try {
        $docker->runOneOffCommandInService($docker->phpService(), SymfonyQualityPreset::ContainerWarmup, suppressCastorError: true);
    } catch (CommandFailedException $commandFailedException) {
        return $commandFailedException->exitCode;
    }

    return (new PhpStan())->run($arguments);
}

/**
 * @param list<string> $arguments
 */
#[AsTask(name: 'quality:rector', description: 'Lance Rector dans le conteneur PHP ; --dry-run pour seulement lister les changements.')]
function rector(#[AsRawTokens] array $arguments = []): int
{
    return (new Rector())->run($arguments);
}

/**
 * @param list<string> $arguments
 */
#[AsTask(name: 'composer:install', description: 'Lance composer install dans le conteneur PHP.')]
function composer_install(#[AsRawTokens] array $arguments = []): void
{
    (new ComposerTool())->installDependencies($arguments);
}

/**
 * @param list<string> $arguments
 */
#[AsTask(name: 'composer:update', description: 'Lance composer update dans le conteneur PHP.')]
function composer_update(#[AsRawTokens] array $arguments = []): void
{
    (new ComposerTool())->updateDependencies($arguments);
}
