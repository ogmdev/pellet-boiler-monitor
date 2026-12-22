<?php

declare(strict_types=1);

namespace App\Touch;

use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class TouchLabels
{
    private const array COMPONENTS = [
        'CAPPL:LOCAL.hk[0].' => TouchComponent::FirstHeatingCircuit,
        'CAPPL:LOCAL.L_hk[0].' => TouchComponent::FirstHeatingCircuit,
        'CAPPL:LOCAL.hk[1].' => TouchComponent::SecondHeatingCircuit,
        'CAPPL:LOCAL.L_hk[1].' => TouchComponent::SecondHeatingCircuit,
        'CAPPL:LOCAL.ww[0].' => TouchComponent::HotWater,
        'CAPPL:LOCAL.L_ww[0].' => TouchComponent::HotWater,
        'CAPPL:FA[0].' => TouchComponent::Boiler,
        'CAPPL:LOCAL.ke_' => TouchComponent::Boiler,
        'CAPPL:LOCAL.' => null,
    ];

    public function __construct(
        private TranslatorInterface $translator,
    ) {
    }

    public function label(string $variable, ?TouchComponent $impliedComponent = null): string
    {
        foreach (self::COMPONENTS as $prefix => $component) {
            if (str_starts_with($variable, $prefix)) {
                $label = $this->withinItsComponent(substr($variable, \strlen($prefix)));

                return null === $component || $component === $impliedComponent ? $label : $component->trans($this->translator).' · '.$label;
            }
        }

        return $variable;
    }

    private function withinItsComponent(string $suffix): string
    {
        return match ($suffix) {
            'L_kesselstatus' => $this->translator->trans('touch.variable.state'),
            'L_kesseltemperatur' => $this->translator->trans('touch.variable.temperature'),
            'L_feuerraumtemperatur' => $this->translator->trans('touch.variable.flame_temperature'),
            'L_brennerstarts' => $this->translator->trans('touch.variable.burner_starts'),
            'L_anzahl_zuendung' => $this->translator->trans('touch.variable.ignitions'),
            'L_brennerlaufzeit_anzeige' => $this->translator->trans('touch.variable.burner_hours'),
            'L_mittlere_laufzeit' => $this->translator->trans('touch.variable.average_burn_duration'),
            'L_fuellstand_aktuell' => $this->translator->trans('touch.variable.silo'),
            'L_aussentemperatur_ist' => $this->translator->trans('touch.variable.outdoor_temperature'),
            'L_zaehler_fehler' => $this->translator->trans('touch.variable.stored_faults'),
            'vorlauftemp_ist' => $this->translator->trans('touch.variable.measured_flow'),
            'vorlauftemp_soll' => $this->translator->trans('touch.variable.flow_target'),
            'einschaltfuehler_ist' => $this->translator->trans('touch.variable.tank_temperature'),
            'anlage_betriebsart' => $this->translator->trans('touch.variable.installation_mode'),
            'betriebsart[1]' => $this->translator->trans('touch.variable.mode'),
            'legionellen_wochentag' => $this->translator->trans('touch.variable.legionella_weekday'),
            'urlaubsprg_aktiviert' => $this->translator->trans('touch.variable.holiday_program'),
            'aktives_zeitprogramm' => $this->translator->trans('touch.variable.active_schedule'),
            'heizgrenze_heizen' => $this->translator->trans('touch.variable.comfort_heating_limit'),
            'heizgrenze_absenken' => $this->translator->trans('touch.variable.reduced_heating_limit'),
            'heizkurve_steigung' => $this->translator->trans('touch.variable.heating_curve_slope'),
            'heizkurve_fusspunkt' => $this->translator->trans('touch.variable.heating_curve_foot'),
            'raumtemp_heizen' => $this->translator->trans('touch.variable.comfort_room_temperature'),
            'raumtemp_absenken' => $this->translator->trans('touch.variable.reduced_room_temperature'),
            'raumtemp_urlaub' => $this->translator->trans('touch.variable.holiday_room_temperature'),
            'vorlauftemp_min' => $this->translator->trans('touch.variable.minimum_flow'),
            'vorlauftemp_max' => $this->translator->trans('touch.variable.maximum_flow'),
            'ueberhoehung' => $this->translator->trans('touch.variable.boost'),
            'temp_heizen' => $this->translator->trans('touch.variable.comfort_temperature'),
            'temp_absenken' => $this->translator->trans('touch.variable.reduced_temperature'),
            'hysterese' => $this->translator->trans('touch.variable.hysteresis'),
            'pe_kesseltemperatur_soll' => $this->translator->trans('touch.variable.target'),
            'pe_abschalttemperatur' => $this->translator->trans('touch.variable.shutdown_temperature'),
            'pe_kesselmindestlaufzeit' => $this->translator->trans('touch.variable.minimum_run_duration'),
            'pe_minimum_stillstandszeit' => $this->translator->trans('touch.variable.minimum_stop_duration'),
            'leistung_brennstoffkorrektur' => $this->translator->trans('touch.variable.fuel_correction'),
            'temp_min' => $this->translator->trans('touch.variable.minimum_temperature'),
            'pumpenfreigabetemp' => $this->translator->trans('touch.variable.pump_release'),
            default => $suffix,
        };
    }
}
