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
use Ogmdev\CastorDevtools\DeveloperGuide;
use Ogmdev\CastorDevtools\DockerCompose;
use Ogmdev\CastorDevtools\Doctor;
use Ogmdev\CastorDevtools\Environment;
use Ogmdev\CastorDevtools\Ingress;
use Ogmdev\CastorDevtools\PhpStan;
use Ogmdev\CastorDevtools\Project;
use Ogmdev\CastorDevtools\Rector;
use Ogmdev\CastorDevtools\SymfonyApp;
use Ogmdev\CastorDevtools\Tasks;

use function Castor\io;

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
    tasks: new Tasks(executable: './castor'),
    containerRoot: '/app',
));

#[AsContext(default: true)]
function behind_local_ingress(): Context
{
    return new Context(environment: ['COMPOSE_FILE' => 'compose.yaml:compose.ingress.yaml']);
}

#[AsTask(name: 'dev:help', description: 'Affiche les commandes du quotidien.')]
function dev_help(): void
{
    (new DeveloperGuide())->showEverydayCommands();
}

#[AsTask(name: 'dev:doctor', description: "Diagnostique l'environnement local : sous-domaines, certificats, Docker, ingress et vhosts.")]
function doctor(): int
{
    return (new Doctor())->run();
}

#[AsTask(name: 'docker:start', description: "Démarre l'ingress partagé puis les conteneurs, ou un service avec --service=.")]
function start(?string $service = null): void
{
    (new Ingress())->ensureRunning();
    (new DockerCompose())->startContainers($service);
    (new Environment())->ensureTlsOnStart($service);
}

#[AsTask(name: 'docker:stop', description: 'Arrête les conteneurs, ou un service avec --service=.')]
function stop(?string $service = null): void
{
    (new DockerCompose())->stopContainers($service);
}

#[AsTask(name: 'docker:restart', description: 'Redémarre les conteneurs, ou un service avec --service=.')]
function restart(?string $service = null): void
{
    (new DockerCompose())->restartContainers($service);
}

#[AsTask(name: 'docker:rebuild-containers', description: 'Reconstruit les images Compose en tirant leurs images de base.')]
function rebuild_containers(bool $noCache = false): void
{
    (new DockerCompose())->rebuildContainers($noCache);
}

#[AsTask(name: 'docker:status', description: "Affiche l'état des conteneurs.")]
function status(): void
{
    (new DockerCompose())->showContainerStatus();
}

#[AsTask(name: 'docker:logs', description: 'Affiche les logs ; --service= et --follow pour le débogage.')]
function logs(?string $service = null, int $tail = 100, bool $follow = false): void
{
    (new DockerCompose())->streamLogs($service, $tail, $follow);
}

#[AsTask(name: 'env:tls', description: 'Installe mkcert si besoin et génère les certificats servis en https sur le port 8443.')]
function env_tls(): void
{
    (new Environment())->enableTls();
}

#[AsTask(name: 'env:urls', description: "Affiche les URL de l'application.")]
function env_urls(): void
{
    (new Environment())->showUrls();
}

#[AsTask(name: 'env:hosts', description: 'Déclare les sous-domaines *.chauffage.localhost dans /etc/hosts.')]
function env_hosts(): void
{
    (new Environment())->applyHosts();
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

const SYMFONY_CONTAINER_WARMUP = ['bin/console', 'cache:warmup', '--env=dev', '--quiet'];

#[AsTask(name: 'quality:check', description: 'Lance toutes les vérifications en lecture seule : PHPStan, Rector, PHP CS Fixer et règles agent.')]
function quality_check(): int
{
    $failedCommands = [];

    foreach ([
        SYMFONY_CONTAINER_WARMUP,
        ...(new PhpStan())->buildCommands(),
        ['vendor/bin/rector', 'process', '--dry-run', '--no-progress-bar'],
        ['vendor/bin/php-cs-fixer', 'fix', '--dry-run', '--diff', '--show-progress=none'],
        ['vendor/bin/sync-agent-rules', '--check'],
    ] as $command) {
        try {
            runInPhpService($command);
        } catch (CommandFailedException) {
            $failedCommands[] = implode(' ', $command);
        }
    }

    if ([] !== $failedCommands) {
        io()->error(['Vérifications en échec :', ...$failedCommands]);

        return 1;
    }

    io()->success('Toutes les vérifications passent.');

    return 0;
}

#[AsTask(name: 'quality:fix', description: 'Applique Rector puis PHP CS Fixer, qui formate ce que Rector écrit.')]
function quality_fix(): int
{
    try {
        runInPhpService(SYMFONY_CONTAINER_WARMUP);
        runInPhpService(['vendor/bin/rector', 'process', '--no-progress-bar']);
        runInPhpService(['vendor/bin/php-cs-fixer', 'fix', '--show-progress=none']);
    } catch (CommandFailedException $commandFailedException) {
        return $commandFailedException->exitCode;
    }

    return 0;
}

/**
 * @param list<string> $command
 */
function runInPhpService(array $command): void
{
    $docker = new DockerCompose();
    $docker->runOneOffCommandInService($docker->phpService(), $command, suppressCastorError: true);
}

/**
 * @param list<string> $arguments
 */
#[AsTask(name: 'quality:phpstan', description: 'Construit le conteneur Symfony de dev puis lance PHPStan dans le conteneur PHP.')]
function phpstan(#[AsRawTokens] array $arguments = []): int
{
    try {
        runInPhpService(SYMFONY_CONTAINER_WARMUP);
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
