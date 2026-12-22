<?php

declare(strict_types=1);

namespace App\Tests\Migrations;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\Migrations\Configuration\Connection\ExistingConnection;
use Doctrine\Migrations\Configuration\Migration\ConfigurationArray;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\MigratorConfiguration;
use Doctrine\Migrations\Version\Version;
use PHPUnit\Framework\TestCase;

abstract class MigrationTestCase extends TestCase
{
    protected Connection $connection;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
    }

    protected function migrateTo(string $version): void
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
    protected function insert(string $table, array $values): void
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
    protected function row(string $sql): array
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
    protected function dump(array $tables): array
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
    protected function json(array $value): string
    {
        return json_encode($value, \JSON_THROW_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION);
    }

    protected function decoded(mixed $json): mixed
    {
        return json_decode(\is_string($json) ? $json : '', true, flags: \JSON_THROW_ON_ERROR);
    }
}
