<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261127120000 extends AbstractMigration
{
    private const array TABLES = [
        'charge_ecs' => 'dhw_charge',
        'controle_silo' => 'silo_check',
        'fichier_journal' => 'imported_logfile',
        'jour' => 'day',
        'livraison' => 'delivery',
        'mesure' => 'measurement',
        'reglage' => 'setting_change',
        'releve' => 'reading',
    ];

    private const array COLUMNS = [
        'cycle' => [
            'debut' => 'started_at',
            'fin' => 'ended_at',
            'minutes_allumage' => 'ignition_minutes',
            'minutes_combustion' => 'combustion_minutes',
            'minutes_fin_combustion' => 'burnout_minutes',
            'temperature_chaudiere_debut' => 'boiler_temperature_start',
            'temperature_chaudiere_fin' => 'boiler_temperature_end',
            'temperature_flamme_max' => 'flame_temperature_max',
            'demarrages' => 'starts',
            'depression_combustion' => 'combustion_draught',
            'consigne_depression_combustion' => 'combustion_draught_setpoint',
        ],
        'day' => [
            'temperature_exterieure_moyenne' => 'outdoor_temperature_average',
            'temperature_exterieure_min' => 'outdoor_temperature_min',
            'temperature_exterieure_max' => 'outdoor_temperature_max',
            'temperature_chaudiere_moyenne' => 'boiler_temperature_average',
            'demarrages' => 'starts',
            'minutes_allumage' => 'ignition_minutes',
            'minutes_combustion' => 'combustion_minutes',
            'minutes_fin_combustion' => 'burnout_minutes',
            'minutes_pompes_circuits' => 'circuit_pump_minutes',
            'minutes_pompe_ecs' => 'dhw_pump_minutes',
            'vis_totale' => 'total_auger',
            'vis_allumage' => 'ignition_auger',
            'vis_combustion' => 'combustion_auger',
            'vis_fin_combustion' => 'burnout_auger',
            'degres_heures' => 'degree_hours',
            'charges_ecs' => 'dhw_charges',
            'demarrages_ecs' => 'dhw_starts',
            'temperature_ecs_min' => 'dhw_temperature_min',
            'temperature_ecs_max' => 'dhw_temperature_max',
            'depression_combustion' => 'combustion_draught',
            'consigne_depression_combustion' => 'combustion_draught_setpoint',
            'plages' => 'slots',
            'trous' => 'gaps',
        ],
        'delivery' => [
            'masse_kg' => 'mass_kg',
            'prix_tonne_centimes' => 'price_per_tonne_cents',
            'frais_centimes' => 'fee_cents',
            'reste_kg' => 'remaining_kg',
            'commentaire' => 'comment',
        ],
        'dhw_charge' => [
            'demande' => 'demanded_at',
            'debut' => 'started_at',
            'fin' => 'ended_at',
            'temperature_ecs_debut' => 'dhw_temperature_start',
            'temperature_ecs_fin' => 'dhw_temperature_end',
            'temperature_chaudiere_debut' => 'boiler_temperature_start',
            'temperature_chaudiere_min' => 'boiler_temperature_min',
            'phase_debut' => 'start_phase',
            'demarrages' => 'starts',
        ],
        'imported_logfile' => [
            'nom' => 'name',
            'taille' => 'size',
            'empreinte' => 'hash',
            'lignes' => 'row_count',
            'importe_le' => 'imported_at',
        ],
        'measurement' => [
            'horodatage' => 'recorded_at',
            'statut' => 'status',
            'temperature_exterieure' => 'outdoor_temperature',
            'temperature_chaudiere' => 'boiler_temperature',
            'consigne_chaudiere' => 'boiler_setpoint',
            'demande_bruleur' => 'burner_demand',
            'temperature_flamme' => 'flame_temperature',
            'consigne_flamme' => 'flame_setpoint',
            'depart1' => 'flow1',
            'consigne_depart1' => 'flow_setpoint1',
            'consigne_ambiance1' => 'room_setpoint1',
            'pompe1' => 'pump1',
            'depart2' => 'flow2',
            'consigne_depart2' => 'flow_setpoint2',
            'consigne_ambiance2' => 'room_setpoint2',
            'pompe2' => 'pump2',
            'ecs' => 'dhw',
            'consigne_ecs' => 'dhw_setpoint',
            'pompe_ecs' => 'dhw_pump',
            'pompe_charge' => 'charge_pump',
            'vis' => 'auger',
            'pause_vis' => 'auger_pause',
            'ventilateur' => 'fan',
            'extracteur' => 'extractor',
            'depression' => 'draught',
            'consigne_depression' => 'draught_setpoint',
            'aspiration' => 'suction',
            'allumeur' => 'igniter',
        ],
        'reading' => [
            'horodatage' => 'recorded_at',
            'valeurs' => 'variables',
        ],
        'setting_change' => [
            'date_effet' => 'effective_at',
            'libelle' => 'label',
            'ancienne_valeur' => 'old_value',
            'nouvelle_valeur' => 'new_value',
            'commentaire' => 'comment',
        ],
        'silo_check' => [
            'reste_kg' => 'remaining_kg',
            'commentaire' => 'comment',
        ],
    ];

    private const array JSON_KEYS = [
        'day' => [
            'circuits' => [
                'minutesPompe' => 'pumpMinutes',
                'consigneMoyenne' => 'averageSetpoint',
                'departMoyen' => 'averageFlow',
                'ecartMoyen' => 'averageDeviation',
                'partJuste' => 'onTargetShare',
                'minutesBornees' => 'boundedMinutes',
                'minutesAuMinimum' => 'minutesAtMinimum',
                'minutesAuMaximum' => 'minutesAtMaximum',
            ],
            'slots' => [
                'chauffage1' => 'heating1',
                'chauffage2' => 'heating2',
                'ecs' => 'dhw',
                'bas' => 'low',
                'plages' => 'slots',
                'debut' => 'start',
                'fin' => 'end',
                'consigne' => 'setpoint',
            ],
            'gaps' => [
                'debut' => 'start',
                'fin' => 'end',
            ],
        ],
        'reading' => [
            'variables' => [
                'libelle' => 'label',
                'valeur' => 'value',
                'affichage' => 'display',
            ],
        ],
    ];

    private const array VALUES = [
        'dhw_charge' => [
            'start_phase' => [
                'allumage' => 'ignition',
                'fin' => 'burnout',
                'aspiration' => 'suction',
                'alarme' => 'alarm',
                'arret' => 'off',
            ],
        ],
        'setting_change' => [
            'source' => [
                'manuelle' => 'manual',
            ],
        ],
    ];

    private const array INDEXES = [
        ['IDX_47DA5C9CE81B0679', 'charge_ecs', 'debut', 'IDX_4B9CEB80D46F4E3', 'dhw_charge', 'started_at'],
        ['IDX_48B0852EAA9E377A', 'controle_silo', 'date', 'IDX_F3FA09C6AA9E377A', 'silo_check', 'date'],
        ['IDX_A60C9F1FAA9E377A', 'livraison', 'date', 'IDX_3781EC10AA9E377A', 'delivery', 'date'],
        ['IDX_B086D193E81B0679', 'cycle', 'debut', 'IDX_B086D193D46F4E3', 'cycle', 'started_at'],
        ['IDX_BA31AAD330F5D226', 'reglage', 'date_effet', 'IDX_7AAB071DE6F4A832', 'setting_change', 'effective_at'],
        ['IDX_DDABFF83BCF025BC', 'releve', 'horodatage', 'IDX_C11AFC41D74808F5', 'reading', 'recorded_at'],
    ];

    private const array UNIQUE_INDEXES = [
        ['UNIQ_A60C9F1FAA9E377AE0EE009E7088C973916FFD0', 'livraison', 'date, masse_kg, prix_tonne_centimes, frais_centimes', 'UNIQ_3781EC10AA9E377A416294D386279C0E6751EBCD', 'delivery', 'date, mass_kg, price_per_tonne_cents, fee_cents'],
    ];

    public function getDescription(): string
    {
        return 'Rename tables, columns, stored JSON keys and stored values from French to English';
    }

    public function up(Schema $schema): void
    {
        foreach (self::TABLES as $french => $english) {
            $this->addSql(\sprintf('ALTER TABLE %s RENAME TO %s', $french, $english));
        }
        foreach (self::COLUMNS as $table => $columns) {
            foreach ($columns as $french => $english) {
                $this->addSql(\sprintf('ALTER TABLE %s RENAME COLUMN %s TO %s', $table, $french, $english));
            }
        }
        foreach (self::JSON_KEYS as $table => $columns) {
            foreach ($columns as $column => $keys) {
                $this->addSql(\sprintf('UPDATE %s SET %s = %s WHERE %2$s IS NOT NULL', $table, $column, $this->replacedKeys($column, $keys)));
            }
        }
        foreach (self::VALUES as $table => $columns) {
            foreach ($columns as $column => $values) {
                foreach ($values as $french => $english) {
                    $this->addSql(\sprintf('UPDATE %s SET %s = ? WHERE %2$s = ?', $table, $column), [$english, $french]);
                }
            }
        }
        foreach (self::INDEXES as [$french, , , $english, $table, $columns]) {
            $this->addSql(\sprintf('DROP INDEX %s', $french));
            $this->addSql(\sprintf('CREATE INDEX %s ON %s (%s)', $english, $table, $columns));
        }
        foreach (self::UNIQUE_INDEXES as [$french, , , $english, $table, $columns]) {
            $this->addSql(\sprintf('DROP INDEX %s', $french));
            $this->addSql(\sprintf('CREATE UNIQUE INDEX %s ON %s (%s)', $english, $table, $columns));
        }
    }

    public function down(Schema $schema): void
    {
        foreach ([...self::INDEXES, ...self::UNIQUE_INDEXES] as [, , , $english]) {
            $this->addSql(\sprintf('DROP INDEX %s', $english));
        }
        foreach (self::VALUES as $table => $columns) {
            foreach ($columns as $column => $values) {
                foreach ($values as $french => $english) {
                    $this->addSql(\sprintf('UPDATE %s SET %s = ? WHERE %2$s = ?', $table, $column), [$french, $english]);
                }
            }
        }
        foreach (self::JSON_KEYS as $table => $columns) {
            foreach ($columns as $column => $keys) {
                $this->addSql(\sprintf('UPDATE %s SET %s = %s WHERE %2$s IS NOT NULL', $table, $column, $this->replacedKeys($column, array_flip($keys))));
            }
        }
        foreach (self::COLUMNS as $table => $columns) {
            foreach ($columns as $french => $english) {
                $this->addSql(\sprintf('ALTER TABLE %s RENAME COLUMN %s TO %s', $table, $english, $french));
            }
        }
        foreach (self::TABLES as $french => $english) {
            $this->addSql(\sprintf('ALTER TABLE %s RENAME TO %s', $english, $french));
        }
        foreach (self::INDEXES as [$french, $table, $columns]) {
            $this->addSql(\sprintf('CREATE INDEX %s ON %s (%s)', $french, $table, $columns));
        }
        foreach (self::UNIQUE_INDEXES as [$french, $table, $columns]) {
            $this->addSql(\sprintf('CREATE UNIQUE INDEX %s ON %s (%s)', $french, $table, $columns));
        }
    }

    /**
     * @param array<string, string> $keys
     */
    private function replacedKeys(string $column, array $keys): string
    {
        $expression = $column;
        foreach ($keys as $from => $to) {
            $expression = \sprintf("replace(%s, '\"%s\":', '\"%s\":')", $expression, $from, $to);
        }

        return $expression;
    }
}
