<?php

declare(strict_types=1);

namespace App\Tests\Migrations;

use App\Migrations\Version20261114184731;
use App\Migrations\Version20261127120000;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\Migrations\Configuration\Connection\ExistingConnection;
use Doctrine\Migrations\Configuration\Migration\ConfigurationArray;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\MigratorConfiguration;
use Doctrine\Migrations\Version\Version;
use PHPUnit\Framework\TestCase;

final class Version20261127120000Test extends TestCase
{
    private const string FRENCH_SCHEMA = Version20261114184731::class;
    private const string ENGLISH_SCHEMA = Version20261127120000::class;

    private Connection $connection;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->migrateTo(self::FRENCH_SCHEMA);
        $this->insert('jour', [
            'date' => '2026-11-01',
            'circuits' => $this->json(['1' => ['minutesPompe' => 600, 'consigneMoyenne' => 38.5, 'departMoyen' => 38.1, 'ecartMoyen' => -0.4, 'partJuste' => 0.9, 'minutesBornees' => 600, 'minutesAuMinimum' => 12, 'minutesAuMaximum' => 0]]),
            'plages' => $this->json([
                'chauffage1' => ['bas' => 17.0, 'plages' => [['debut' => '06:00', 'fin' => '22:00', 'consigne' => 21.0]]],
                'chauffage2' => ['bas' => 18.0, 'plages' => []],
                'ecs' => ['bas' => 10.0, 'plages' => [['debut' => '05:00', 'fin' => '06:00', 'consigne' => 48.0]]],
            ]),
            'trous' => $this->json([['debut' => '03:10', 'fin' => '03:40', 'minutes' => 30]]),
        ]);
        $this->insert('releve', [
            'horodatage' => '2026-11-01 10:00:00',
            'valeurs' => $this->json(['CAPPL:FA[0].L_kesseltemperatur' => ['libelle' => 'Température chaudière', 'valeur' => 71.2, 'affichage' => '71,2 °C']]),
        ]);
        $this->insert('charge_ecs', ['phase_debut' => 'fin']);
        $this->insert('reglage', ['libelle' => 'Pente', 'source' => 'manuelle']);
    }

    public function testTranslatesTheStoredJsonKeysAndValues(): void
    {
        $this->migrateTo(self::ENGLISH_SCHEMA);

        self::assertSame(
            [
                'circuits' => ['1' => ['pumpMinutes' => 600, 'averageSetpoint' => 38.5, 'averageFlow' => 38.1, 'averageDeviation' => -0.4, 'onTargetShare' => 0.9, 'boundedMinutes' => 600, 'minutesAtMinimum' => 12, 'minutesAtMaximum' => 0]],
                'slots' => [
                    'heating1' => ['low' => 17.0, 'slots' => [['start' => '06:00', 'end' => '22:00', 'setpoint' => 21.0]]],
                    'heating2' => ['low' => 18.0, 'slots' => []],
                    'dhw' => ['low' => 10.0, 'slots' => [['start' => '05:00', 'end' => '06:00', 'setpoint' => 48.0]]],
                ],
                'gaps' => [['start' => '03:10', 'end' => '03:40', 'minutes' => 30]],
            ],
            array_map($this->decoded(...), $this->row('SELECT circuits, slots, gaps FROM day')),
        );
        self::assertSame(
            ['CAPPL:FA[0].L_kesseltemperatur' => ['label' => 'Température chaudière', 'value' => 71.2, 'display' => '71,2 °C']],
            $this->decoded($this->row('SELECT variables FROM reading')['variables']),
        );
        self::assertSame('burnout', $this->row('SELECT start_phase FROM dhw_charge')['start_phase']);
        self::assertSame('manual', $this->row('SELECT source FROM setting_change')['source']);
    }

    public function testRollsBackToTheFrenchData(): void
    {
        $before = $this->dump(['jour', 'releve', 'charge_ecs', 'reglage']);

        $this->migrateTo(self::ENGLISH_SCHEMA);
        $this->migrateTo(self::FRENCH_SCHEMA);

        self::assertSame($before, $this->dump(['jour', 'releve', 'charge_ecs', 'reglage']));
    }

    private function migrateTo(string $version): void
    {
        $migrations = DependencyFactory::fromConnection(
            new ConfigurationArray(['migrations_paths' => ['App\Migrations' => \dirname(__DIR__, 2).'/src/Migrations']]),
            new ExistingConnection($this->connection),
        );
        $migrations->getMetadataStorage()->ensureInitialized();
        $plan = $migrations->getMigrationPlanCalculator()->getPlanUntilVersion(new Version($version));
        $migrations->getMigrator()->migrate($plan, new MigratorConfiguration());
    }

    /**
     * @param array<string, string> $values
     */
    private function insert(string $table, array $values): void
    {
        $required = $this->connection->fetchAllKeyValue('SELECT name, type FROM pragma_table_info(?) WHERE "notnull" = 1 AND dflt_value IS NULL AND pk = 0', [$table]);
        foreach ($required as $name => $type) {
            if (!\is_string($name) || !\is_string($type) || isset($values[$name])) {
                continue;
            }
            $values[$name] = match (true) {
                str_contains($type, 'DATE') => '2026-11-01 00:00:00',
                str_contains($type, 'CHAR'), str_contains($type, 'CLOB') => '',
                default => '0',
            };
        }
        $this->connection->insert($table, $values);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(string $sql): array
    {
        $row = $this->connection->fetchAssociative($sql);
        self::assertIsArray($row);

        return $row;
    }

    /**
     * @param list<string> $tables
     *
     * @return array<string, list<array<string, mixed>>>
     */
    private function dump(array $tables): array
    {
        $rows = [];
        foreach ($tables as $table) {
            $rows[$table] = $this->connection->fetchAllAssociative(\sprintf('SELECT * FROM %s', $table));
        }

        return $rows;
    }

    /**
     * @param array<mixed> $value
     */
    private function json(array $value): string
    {
        return json_encode($value, \JSON_THROW_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION);
    }

    private function decoded(mixed $json): mixed
    {
        return json_decode(\is_string($json) ? $json : '', true, flags: \JSON_THROW_ON_ERROR);
    }
}
