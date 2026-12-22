<?php

declare(strict_types=1);

namespace App\Tests\Migrations;

use App\Migrations\Version20261114184731;
use App\Migrations\Version20261127120000;

final class Version20261127120000Test extends MigrationTestCase
{
    private const string FRENCH_SCHEMA = Version20261114184731::class;
    private const string ENGLISH_SCHEMA = Version20261127120000::class;

    protected function setUp(): void
    {
        parent::setUp();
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
}
