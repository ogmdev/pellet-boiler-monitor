<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261221160000 extends AbstractMigration
{
    private const int JSON_FLAGS = \JSON_THROW_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION;

    public function getDescription(): string
    {
        return 'Store the unit and the decimals of each read variable instead of its label and its formatted text';
    }

    public function up(Schema $schema): void
    {
        $this->rewriteVariables(self::withUnitAndDecimals(...));
    }

    public function down(Schema $schema): void
    {
        $this->rewriteVariables(self::withLabelAndDisplay(...));
    }

    /**
     * @param \Closure(string, array<mixed>): array<string, mixed> $rewritten
     */
    private function rewriteVariables(\Closure $rewritten): void
    {
        foreach ($this->connection->fetchAllKeyValue('SELECT id, variables FROM reading') as $id => $json) {
            $variables = json_decode(\is_string($json) ? $json : '', true, flags: \JSON_THROW_ON_ERROR);
            if (!\is_array($variables)) {
                continue;
            }
            foreach ($variables as $name => $variable) {
                $variables[$name] = $rewritten((string) $name, \is_array($variable) ? $variable : []);
            }
            $this->addSql('UPDATE reading SET variables = ? WHERE id = ?', [json_encode($variables, self::JSON_FLAGS), $id]);
        }
    }

    /**
     * @param array<mixed> $variable
     *
     * @return array{value: float|string|null, unit: string, decimals: int}
     */
    private static function withUnitAndDecimals(string $name, array $variable): array
    {
        $value = $variable['value'] ?? null;
        if (!\is_float($value) && !\is_int($value)) {
            return ['value' => \is_string($value) ? $value : null, 'unit' => '', 'decimals' => 0];
        }
        $display = $variable['display'] ?? '';
        preg_match('/^-?[\d ]+(?:,(?<decimals>\d+))?(?: (?<unit>.+))?$/u', \is_string($display) ? $display : '', $parts);

        return ['value' => (float) $value, 'unit' => $parts['unit'] ?? '', 'decimals' => \strlen($parts['decimals'] ?? '')];
    }

    /**
     * @param array<mixed> $variable
     *
     * @return array{label: string, value: float|string|null, display: string}
     */
    private static function withLabelAndDisplay(string $name, array $variable): array
    {
        $value = $variable['value'] ?? null;
        $unit = $variable['unit'] ?? '';
        $decimals = $variable['decimals'] ?? 0;
        if (!\is_float($value) && !\is_int($value)) {
            return ['label' => $name, 'value' => \is_string($value) ? $value : null, 'display' => \is_string($value) ? $value : ''];
        }
        $text = number_format((float) $value, \is_int($decimals) ? $decimals : 0, ',', ' ');

        return ['label' => $name, 'value' => (float) $value, 'display' => \is_string($unit) && '' !== $unit ? $text.' '.$unit : $text];
    }
}
