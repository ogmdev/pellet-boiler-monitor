<?php

declare(strict_types=1);

namespace App\HomeAutomation;

use App\Entity\Reading;
use App\Monitoring\BoilerClock;
use App\Touch\TouchVariables;

final class HomeAssistantBoiler
{
    public const string IDENTIFIER = 'okofen_boiler';
    public const string DISCOVERY_TOPIC = 'homeassistant/device/'.self::IDENTIFIER.'/config';
    public const string STATE_TOPIC = 'heating/state';
    public const string SETTINGS_TOPIC = 'heating/settings';
    public const int SECONDS_BEFORE_EXPIRY = 300;
    public const int SETTINGS_SECONDS_BEFORE_EXPIRY = 10800;

    private const string SETTING_PREFIX = 'setting_';
    private const string BOILER_COMPONENT = 'Chaudière · ';

    private const array TEMPERATURES = [
        'heizgrenze_heizen',
        'heizgrenze_absenken',
        'heizkurve_fusspunkt',
        'raumtemp_heizen',
        'raumtemp_absenken',
        'raumtemp_urlaub',
        'vorlauftemp_min',
        'vorlauftemp_max',
        'temp_heizen',
        'temp_absenken',
        'pe_kesseltemperatur_soll',
        'pe_abschalttemperatur',
        'ke_temp_min',
        'ke_pumpenfreigabetemp',
    ];

    private const array DIFFERENTIALS = ['ueberhoehung', 'hysterese'];

    private const array DURATIONS = ['pe_kesselmindestlaufzeit', 'pe_minimum_stillstandszeit'];

    /**
     * @return list<HomeAssistantEntity>
     */
    public static function entities(): array
    {
        return [
            new HomeAssistantEntity('state', 'État', variable: TouchVariables::BOILER_STATE),
            self::temperature('boiler_temperature', 'Température chaudière', TouchVariables::BOILER_TEMPERATURE),
            self::temperature('flame_temperature', 'Température de flamme', 'CAPPL:FA[0].L_feuerraumtemperatur'),
            self::temperature('outdoor_temperature', 'Température extérieure (sonde)', TouchVariables::OUTDOOR_TEMPERATURE),
            self::temperature('radiator_flow', 'Départ circuit 1', 'CAPPL:LOCAL.L_hk[0].vorlauftemp_ist'),
            self::temperature('radiator_flow_setpoint', 'Consigne de départ circuit 1', 'CAPPL:LOCAL.L_hk[0].vorlauftemp_soll'),
            self::temperature('floor_flow', 'Départ circuit 2', 'CAPPL:LOCAL.L_hk[1].vorlauftemp_ist'),
            self::temperature('floor_flow_setpoint', 'Consigne de départ circuit 2', 'CAPPL:LOCAL.L_hk[1].vorlauftemp_soll'),
            self::temperature('dhw_temperature', 'Température du ballon', 'CAPPL:LOCAL.L_ww[0].einschaltfuehler_ist'),
            new HomeAssistantEntity('starts', 'Démarrages du brûleur', variable: TouchVariables::STARTS, stateClass: 'total_increasing', integer: true),
            new HomeAssistantEntity('ignitions', 'Allumages', variable: TouchVariables::IGNITIONS, stateClass: 'total_increasing', integer: true),
            new HomeAssistantEntity('faults', 'Défauts en mémoire', variable: TouchVariables::FAULTS, stateClass: 'measurement', diagnostic: true, integer: true),
            new HomeAssistantEntity('fault', 'Défaut', 'binary_sensor', deviceClass: 'problem'),
            new HomeAssistantEntity('clock_offset', 'Écart de l\'horloge', deviceClass: 'duration', stateClass: 'measurement', unit: 's', diagnostic: true),
            new HomeAssistantEntity('clock_drifted', 'Horloge déréglée', 'binary_sensor', deviceClass: 'problem', diagnostic: true),
            new HomeAssistantEntity('reachable', 'Lecture de la chaudière', 'binary_sensor', deviceClass: 'connectivity', diagnostic: true),
        ];
    }

    /**
     * @return list<HomeAssistantEntity>
     */
    public static function settings(): array
    {
        return array_map(self::setting(...), TouchVariables::SETTINGS);
    }

    /**
     * @return array{dev: array{ids: list<string>, name: string, mf: string, mdl: string}, o: array{name: string}, cmps: array<string, array<string, string|int>>, state_topic: string, qos: int}
     */
    public static function discovery(): array
    {
        $components = [];
        foreach (self::entities() as $entity) {
            $components[$entity->key] = $entity->configuration(self::SECONDS_BEFORE_EXPIRY);
        }
        foreach (self::settings() as $entity) {
            $components[$entity->key] = $entity->configuration(self::SETTINGS_SECONDS_BEFORE_EXPIRY, self::SETTINGS_TOPIC);
        }

        return [
            'dev' => [
                'ids' => [self::IDENTIFIER],
                'name' => 'Chaudière',
                'mf' => 'ÖkoFEN',
                'mdl' => 'Pellematic',
            ],
            'o' => ['name' => 'suivi'],
            'cmps' => $components,
            'state_topic' => self::STATE_TOPIC,
            'qos' => 0,
        ];
    }

    /**
     * @return array<string, string|int|float|null>
     */
    public static function state(?Reading $reading, ?int $clockOffset, \DateTimeImmutable $instant): array
    {
        $state = [
            'recorded_at' => ($reading?->getRecordedAt() ?? $instant)->format(\DATE_ATOM),
            'reachable' => self::binary($reading instanceof Reading),
        ];
        foreach (self::entities() as $entity) {
            if (null === $entity->variable) {
                continue;
            }
            $value = $reading?->value($entity->variable);
            $state[$entity->key] = $entity->integer && \is_float($value) ? (int) round($value) : $value;
        }
        $faults = $state['faults'] ?? null;
        $state['fault'] = \is_int($faults) ? self::binary($faults > 0) : null;
        $state['clock_offset'] = $clockOffset;
        $state['clock_drifted'] = null === $clockOffset ? null : self::binary(BoilerClock::isDrifted($clockOffset));

        return $state;
    }

    /**
     * @return array<string, string|float|null>
     */
    public static function settingsState(Reading $reading): array
    {
        $state = ['recorded_at' => $reading->getRecordedAt()->format(\DATE_ATOM)];
        foreach (self::settings() as $entity) {
            $state[$entity->key] = null === $entity->variable ? null : $reading->value($entity->variable);
        }

        return $state;
    }

    private static function setting(string $variable): HomeAssistantEntity
    {
        $key = self::SETTING_PREFIX.trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower(substr($variable, \strlen('CAPPL:')))), '_');
        $label = TouchVariables::label($variable, '');
        if (str_starts_with($label, self::BOILER_COMPONENT)) {
            $label = substr($label, \strlen(self::BOILER_COMPONENT));
        }
        [$deviceClass, $unit] = match (true) {
            self::endsWithOneOf($variable, self::TEMPERATURES) => ['temperature', '°C'],
            self::endsWithOneOf($variable, self::DIFFERENTIALS) => [null, 'K'],
            self::endsWithOneOf($variable, self::DURATIONS) => ['duration', 'min'],
            default => [null, null],
        };

        return new HomeAssistantEntity($key, $label, variable: $variable, deviceClass: $deviceClass, unit: $unit, diagnostic: true);
    }

    /**
     * @param list<string> $suffixes
     */
    private static function endsWithOneOf(string $variable, array $suffixes): bool
    {
        return array_any($suffixes, static fn (string $suffix): bool => str_ends_with($variable, '.'.$suffix));
    }

    private static function temperature(string $key, string $name, string $variable): HomeAssistantEntity
    {
        return new HomeAssistantEntity($key, $name, variable: $variable, deviceClass: 'temperature', stateClass: 'measurement', unit: '°C');
    }

    private static function binary(bool $on): string
    {
        return $on ? 'ON' : 'OFF';
    }
}
