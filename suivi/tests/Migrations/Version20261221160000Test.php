<?php

declare(strict_types=1);

namespace App\Tests\Migrations;

use App\Migrations\Version20261210120000;
use App\Migrations\Version20261221160000;

final class Version20261221160000Test extends MigrationTestCase
{
    private const string LABEL_AND_DISPLAY = Version20261210120000::class;
    private const string UNIT_AND_DECIMALS = Version20261221160000::class;

    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateTo(self::LABEL_AND_DISPLAY);
        $this->insert('reading', [
            'recorded_at' => '2026-12-21 10:07:00',
            'variables' => $this->json([
                'CAPPL:FA[0].L_kesseltemperatur' => ['label' => 'CAPPL:FA[0].L_kesseltemperatur', 'value' => 71.2, 'display' => '71,2 °C'],
                'CAPPL:LOCAL.L_aussentemperatur_ist' => ['label' => 'CAPPL:LOCAL.L_aussentemperatur_ist', 'value' => -3.5, 'display' => '-3,5 °C'],
                'CAPPL:FA[0].L_brennerstarts' => ['label' => 'CAPPL:FA[0].L_brennerstarts', 'value' => 47642.0, 'display' => '47 642'],
                'CAPPL:FA[0].L_fuellstand_aktuell' => ['label' => 'CAPPL:FA[0].L_fuellstand_aktuell', 'value' => 2675.0, 'display' => '2 675 kg'],
                'CAPPL:FA[0].L_kesselstatus' => ['label' => 'CAPPL:FA[0].L_kesselstatus', 'value' => 'Arrêt', 'display' => 'Arrêt'],
                'CAPPL:LOCAL.L_ww[0].einschaltfuehler_ist' => ['label' => 'CAPPL:LOCAL.L_ww[0].einschaltfuehler_ist', 'value' => null, 'display' => ''],
            ]),
        ]);
    }

    public function testKeepsTheUnitAndTheDecimalsOfEachStoredValue(): void
    {
        $this->migrateTo(self::UNIT_AND_DECIMALS);

        self::assertSame(
            [
                'CAPPL:FA[0].L_kesseltemperatur' => ['value' => 71.2, 'unit' => '°C', 'decimals' => 1],
                'CAPPL:LOCAL.L_aussentemperatur_ist' => ['value' => -3.5, 'unit' => '°C', 'decimals' => 1],
                'CAPPL:FA[0].L_brennerstarts' => ['value' => 47642.0, 'unit' => '', 'decimals' => 0],
                'CAPPL:FA[0].L_fuellstand_aktuell' => ['value' => 2675.0, 'unit' => 'kg', 'decimals' => 0],
                'CAPPL:FA[0].L_kesselstatus' => ['value' => 'Arrêt', 'unit' => '', 'decimals' => 0],
                'CAPPL:LOCAL.L_ww[0].einschaltfuehler_ist' => ['value' => null, 'unit' => '', 'decimals' => 0],
            ],
            $this->decoded($this->row('SELECT variables FROM reading')['variables']),
        );
    }

    public function testRollsBackToTheFormattedTextWithTheVariableNameAsLabel(): void
    {
        $before = $this->dump(['reading']);

        $this->migrateTo(self::UNIT_AND_DECIMALS);
        $this->migrateTo(self::LABEL_AND_DISPLAY);

        self::assertSame($before, $this->dump(['reading']));
    }
}
