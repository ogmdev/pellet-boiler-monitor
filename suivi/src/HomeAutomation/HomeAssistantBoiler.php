<?php

declare(strict_types=1);

namespace App\HomeAutomation;

use App\Entity\Reading;
use App\Monitoring\BoilerClock;
use App\Touch\TouchComponent;
use App\Touch\TouchLabels;
use App\Touch\TouchVariables;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class HomeAssistantBoiler
{
    public const string IDENTIFIER = 'okofen_boiler';
    public const string DISCOVERY_TOPIC = 'homeassistant/device/'.self::IDENTIFIER.'/config';
    public const string STATE_TOPIC = 'heating/state';
    public const string SETTINGS_TOPIC = 'heating/settings';
    public const int SECONDS_BEFORE_EXPIRY = 300;
    public const int SETTINGS_SECONDS_BEFORE_EXPIRY = 10800;
    public const int JSON_FLAGS = \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES;

    private const string SETTING_PREFIX = 'setting_';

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

    public function __construct(
        private TouchLabels $labels,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @return list<HomeAssistantEntity>
     */
    public function entities(): array
    {
        return [
            new HomeAssistantEntity('state', $this->translator->trans('home_assistant.entity.state'), variable: TouchVariables::BOILER_STATE),
            self::temperature('boiler_temperature', $this->translator->trans('home_assistant.entity.boiler_temperature'), TouchVariables::BOILER_TEMPERATURE),
            self::temperature('flame_temperature', $this->translator->trans('home_assistant.entity.flame_temperature'), 'CAPPL:FA[0].L_feuerraumtemperatur'),
            self::temperature('outdoor_temperature', $this->translator->trans('home_assistant.entity.outdoor_temperature'), TouchVariables::OUTDOOR_TEMPERATURE),
            self::temperature('radiator_flow', $this->translator->trans('home_assistant.entity.radiator_flow'), 'CAPPL:LOCAL.L_hk[0].vorlauftemp_ist'),
            self::temperature('radiator_flow_setpoint', $this->translator->trans('home_assistant.entity.radiator_flow_setpoint'), 'CAPPL:LOCAL.L_hk[0].vorlauftemp_soll'),
            self::temperature('floor_flow', $this->translator->trans('home_assistant.entity.floor_flow'), 'CAPPL:LOCAL.L_hk[1].vorlauftemp_ist'),
            self::temperature('floor_flow_setpoint', $this->translator->trans('home_assistant.entity.floor_flow_setpoint'), 'CAPPL:LOCAL.L_hk[1].vorlauftemp_soll'),
            self::temperature('dhw_temperature', $this->translator->trans('home_assistant.entity.dhw_temperature'), 'CAPPL:LOCAL.L_ww[0].einschaltfuehler_ist'),
            new HomeAssistantEntity('starts', $this->translator->trans('home_assistant.entity.starts'), variable: TouchVariables::STARTS, stateClass: 'total_increasing', integer: true),
            new HomeAssistantEntity('ignitions', $this->translator->trans('home_assistant.entity.ignitions'), variable: TouchVariables::IGNITIONS, stateClass: 'total_increasing', integer: true),
            new HomeAssistantEntity('faults', $this->translator->trans('home_assistant.entity.faults'), variable: TouchVariables::FAULTS, stateClass: 'measurement', diagnostic: true, integer: true),
            new HomeAssistantEntity('fault', $this->translator->trans('home_assistant.entity.fault'), 'binary_sensor', deviceClass: 'problem'),
            new HomeAssistantEntity('clock_offset', $this->translator->trans('home_assistant.entity.clock_offset'), deviceClass: 'duration', stateClass: 'measurement', unit: 's', diagnostic: true),
            new HomeAssistantEntity('clock_drifted', $this->translator->trans('home_assistant.entity.clock_drifted'), 'binary_sensor', deviceClass: 'problem', diagnostic: true),
            new HomeAssistantEntity('reachable', $this->translator->trans('home_assistant.entity.reachable'), 'binary_sensor', deviceClass: 'connectivity', diagnostic: true),
        ];
    }

    /**
     * @return list<HomeAssistantEntity>
     */
    public function settings(): array
    {
        return array_map($this->setting(...), TouchVariables::SETTINGS);
    }

    /**
     * @return array{dev: array{ids: list<string>, name: string, mf: string, mdl: string}, o: array{name: string}, cmps: array<string, array<string, string|int>>, state_topic: string, qos: int}
     */
    public function discovery(): array
    {
        $components = [];
        foreach ($this->entities() as $entity) {
            $components[$entity->key] = $entity->configuration(self::SECONDS_BEFORE_EXPIRY);
        }
        foreach ($this->settings() as $entity) {
            $components[$entity->key] = $entity->configuration(self::SETTINGS_SECONDS_BEFORE_EXPIRY, self::SETTINGS_TOPIC);
        }

        return [
            'dev' => [
                'ids' => [self::IDENTIFIER],
                'name' => TouchComponent::Boiler->trans($this->translator),
                'mf' => 'ÖkoFEN',
                'mdl' => 'Pellematic',
            ],
            'o' => ['name' => 'pellet-boiler-monitor'],
            'cmps' => $components,
            'state_topic' => self::STATE_TOPIC,
            'qos' => 0,
        ];
    }

    /**
     * @return array<string, string|int|float|null>
     */
    public function state(?Reading $reading, ?int $clockOffset, \DateTimeImmutable $instant): array
    {
        $state = [
            'recorded_at' => ($reading?->getRecordedAt() ?? $instant)->format(\DATE_ATOM),
            'reachable' => self::binary($reading instanceof Reading),
        ];
        foreach ($this->entities() as $entity) {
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
    public function settingsState(Reading $reading): array
    {
        $state = ['recorded_at' => $reading->getRecordedAt()->format(\DATE_ATOM)];
        foreach (TouchVariables::SETTINGS as $variable) {
            $state[self::settingKey($variable)] = $reading->value($variable);
        }

        return $state;
    }

    private function setting(string $variable): HomeAssistantEntity
    {
        [$deviceClass, $unit] = match (true) {
            self::endsWithOneOf($variable, self::TEMPERATURES) => ['temperature', '°C'],
            self::endsWithOneOf($variable, self::DIFFERENTIALS) => [null, 'K'],
            self::endsWithOneOf($variable, self::DURATIONS) => ['duration', 'min'],
            default => [null, null],
        };

        return new HomeAssistantEntity(self::settingKey($variable), $this->labels->label($variable, TouchComponent::Boiler), variable: $variable, deviceClass: $deviceClass, unit: $unit, diagnostic: true);
    }

    private static function settingKey(string $variable): string
    {
        return self::SETTING_PREFIX.trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower(substr($variable, \strlen('CAPPL:')))), '_');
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
