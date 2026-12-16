<?php

declare(strict_types=1);

namespace App\Tests\HomeAutomation;

use App\Entity\Reading;
use App\HomeAutomation\HomeAssistantBoiler;
use App\HomeAutomation\HomeAssistantEntity;
use App\Touch\TouchVariable;
use App\Touch\TouchVariables;
use PHPUnit\Framework\TestCase;

final class HomeAssistantBoilerTest extends TestCase
{
    public function testTheDiscoveryDescribesADeviceWithoutAnyCommand(): void
    {
        $discovery = HomeAssistantBoiler::discovery();

        self::assertSame(['okofen_boiler'], $discovery['dev']['ids']);
        self::assertSame('suivi', $discovery['o']['name']);
        self::assertSame('heating/state', $discovery['state_topic']);
        self::assertStringNotContainsString('command', json_encode($discovery, \JSON_THROW_ON_ERROR));
        $credentials = array_column($discovery['cmps'], 'unique_id');
        self::assertCount(\count($discovery['cmps']), array_unique($credentials));
        foreach ($discovery['cmps'] as $key => $component) {
            self::assertContains($component['p'], ['sensor', 'binary_sensor']);
            self::assertSame('okofen_boiler_'.$key, $component['unique_id']);
            self::assertSame('{{ value_json.'.$key.' }}', $component['value_template']);
        }
        foreach (HomeAssistantBoiler::entities() as $entity) {
            self::assertSame(300, $discovery['cmps'][$entity->key]['expire_after']);
            self::assertArrayNotHasKey('state_topic', $discovery['cmps'][$entity->key]);
        }
        self::assertSame(['p' => 'sensor', 'name' => 'Température chaudière', 'unique_id' => 'okofen_boiler_boiler_temperature', 'value_template' => '{{ value_json.boiler_temperature }}', 'device_class' => 'temperature', 'state_class' => 'measurement', 'unit_of_measurement' => '°C', 'expire_after' => 300], $discovery['cmps']['boiler_temperature']);
        self::assertSame('total_increasing', $discovery['cmps']['starts']['state_class']);
        self::assertSame('diagnostic', $discovery['cmps']['reachable']['entity_category']);
    }

    public function testTheStateRepeatsTheReadingAndDerivesTheAlerts(): void
    {
        $reading = Reading::fromVariables(new \DateTimeImmutable('2026-11-04 10:15:00', new \DateTimeZone('UTC')), [
            TouchVariables::BOILER_STATE => new TouchVariable(TouchVariables::BOILER_STATE, 'Etat', '4', null, '', ['Réamorcage', 'Démarrage', 'Allumage', 'Allumage stab', 'Combustion'], true),
            TouchVariables::BOILER_TEMPERATURE => new TouchVariable(TouchVariables::BOILER_TEMPERATURE, 'T', '712', 10, '°C', [], true),
            TouchVariables::STARTS => new TouchVariable(TouchVariables::STARTS, 'Dém', '47642', null, '', [], true),
            TouchVariables::FAULTS => new TouchVariable(TouchVariables::FAULTS, '', '2', null, '', [], true),
            'CAPPL:LOCAL.L_ww[0].einschaltfuehler_ist' => new TouchVariable('CAPPL:LOCAL.L_ww[0].einschaltfuehler_ist', 'T', '???', 10, '°C', [], false),
        ]);

        $state = HomeAssistantBoiler::state($reading, 420, new \DateTimeImmutable('2026-11-04 10:16:00'));

        self::assertSame('2026-11-04T10:15:00+00:00', $state['recorded_at']);
        self::assertSame('ON', $state['reachable']);
        self::assertSame('Combustion', $state['state']);
        self::assertSame(71.2, $state['boiler_temperature']);
        self::assertSame(47642, $state['starts']);
        self::assertSame(2, $state['faults']);
        self::assertSame('ON', $state['fault']);
        self::assertNull($state['dhw_temperature']);
        self::assertSame(420, $state['clock_offset']);
        self::assertSame('ON', $state['clock_drifted']);
        $keys = array_map(static fn (HomeAssistantEntity $entity): string => $entity->key, HomeAssistantBoiler::entities());
        self::assertSame([], array_diff($keys, array_keys($state)));
    }

    public function testSettingsArePublicDiagnosticsOnTheirOwnTopic(): void
    {
        $components = HomeAssistantBoiler::discovery()['cmps'];
        $settings = HomeAssistantBoiler::settings();

        self::assertCount(\count(TouchVariables::SETTINGS), $settings);
        foreach ($settings as $entity) {
            self::assertStringStartsWith('setting_', $entity->key);
            self::assertSame('sensor', $components[$entity->key]['p']);
            self::assertSame('heating/settings', $components[$entity->key]['state_topic']);
            self::assertSame(10800, $components[$entity->key]['expire_after']);
            self::assertSame('diagnostic', $components[$entity->key]['entity_category']);
            self::assertArrayNotHasKey('state_class', $components[$entity->key]);
        }
        self::assertSame(['p' => 'sensor', 'state_topic' => 'heating/settings', 'name' => 'Chauffage 1 · Pente de la courbe de chauffe', 'unique_id' => 'okofen_boiler_setting_local_hk_0_heizkurve_steigung', 'value_template' => '{{ value_json.setting_local_hk_0_heizkurve_steigung }}', 'entity_category' => 'diagnostic', 'expire_after' => 10800], $components['setting_local_hk_0_heizkurve_steigung']);
        self::assertSame('Chauffage 2 · Mode', $components['setting_local_hk_1_betriebsart_1']['name']);
        self::assertSame(['temperature', '°C'], [$components['setting_fa_0_pe_abschalttemperatur']['device_class'], $components['setting_fa_0_pe_abschalttemperatur']['unit_of_measurement']]);
        self::assertSame('Température d\'arrêt', $components['setting_fa_0_pe_abschalttemperatur']['name']);
        self::assertSame('K', $components['setting_local_ww_0_hysterese']['unit_of_measurement']);
        self::assertArrayNotHasKey('device_class', $components['setting_local_ww_0_hysterese']);
        self::assertSame(['duration', 'min'], [$components['setting_fa_0_pe_kesselmindestlaufzeit']['device_class'], $components['setting_fa_0_pe_kesselmindestlaufzeit']['unit_of_measurement']]);
    }

    public function testTheSettingsStateRepeatsTheReadingValues(): void
    {
        $reading = Reading::fromVariables(new \DateTimeImmutable('2026-11-14 18:07:00', new \DateTimeZone('UTC')), [
            'CAPPL:LOCAL.ww[0].temp_heizen' => new TouchVariable('CAPPL:LOCAL.ww[0].temp_heizen', 'T', '480', 10, '°C', [], true),
            'CAPPL:LOCAL.hk[1].betriebsart[1]' => new TouchVariable('CAPPL:LOCAL.hk[1].betriebsart[1]', 'Mode', '1', null, '', ['Arrêt', 'Auto', 'Confort'], true),
        ]);

        $state = HomeAssistantBoiler::settingsState($reading);

        self::assertSame('2026-11-14T18:07:00+00:00', $state['recorded_at']);
        self::assertSame(48.0, $state['setting_local_ww_0_temp_heizen']);
        self::assertSame('Auto', $state['setting_local_hk_1_betriebsart_1']);
        self::assertNull($state['setting_fa_0_pe_abschalttemperatur']);
        self::assertCount(\count(TouchVariables::SETTINGS) + 1, $state);
    }

    public function testWithoutReadingOnlyTheCollectIsKnown(): void
    {
        $state = HomeAssistantBoiler::state(null, null, new \DateTimeImmutable('2026-11-04 10:16:00', new \DateTimeZone('UTC')));

        self::assertSame('2026-11-04T10:16:00+00:00', $state['recorded_at']);
        self::assertSame('OFF', $state['reachable']);
        unset($state['recorded_at'], $state['reachable']);
        self::assertSame([], array_filter($state, static fn (mixed $value): bool => null !== $value));
    }
}
