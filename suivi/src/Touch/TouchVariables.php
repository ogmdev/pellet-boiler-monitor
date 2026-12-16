<?php

declare(strict_types=1);

namespace App\Touch;

final class TouchVariables
{
    public const string BOILER_STATE = 'CAPPL:FA[0].L_kesselstatus';
    public const string BOILER_TEMPERATURE = 'CAPPL:FA[0].L_kesseltemperatur';
    public const string OUTDOOR_TEMPERATURE = 'CAPPL:LOCAL.L_aussentemperatur_ist';
    public const string STARTS = 'CAPPL:FA[0].L_brennerstarts';
    public const string IGNITIONS = 'CAPPL:FA[0].L_anzahl_zuendung';
    public const string BURNER_HOURS = 'CAPPL:FA[0].L_brennerlaufzeit_anzeige';
    public const string SILO = 'CAPPL:FA[0].L_fuellstand_aktuell';
    public const string FAULTS = 'CAPPL:LOCAL.L_zaehler_fehler';
    public const string CLOCK = 'CAPPL:LOCAL.L_fernwartung_datum_zeit_sek';

    public const array READING = [
        self::BOILER_STATE,
        self::BOILER_TEMPERATURE,
        'CAPPL:FA[0].L_feuerraumtemperatur',
        self::OUTDOOR_TEMPERATURE,
        self::STARTS,
        self::IGNITIONS,
        self::BURNER_HOURS,
        'CAPPL:FA[0].L_mittlere_laufzeit',
        self::SILO,
        self::FAULTS,
        'CAPPL:LOCAL.L_hk[0].vorlauftemp_ist',
        'CAPPL:LOCAL.L_hk[0].vorlauftemp_soll',
        'CAPPL:LOCAL.L_hk[1].vorlauftemp_ist',
        'CAPPL:LOCAL.L_hk[1].vorlauftemp_soll',
        'CAPPL:LOCAL.L_ww[0].einschaltfuehler_ist',
    ];

    public const array SETTINGS = [
        'CAPPL:LOCAL.anlage_betriebsart',
        'CAPPL:LOCAL.hk[0].betriebsart[1]',
        'CAPPL:LOCAL.hk[0].urlaubsprg_aktiviert',
        'CAPPL:LOCAL.hk[0].aktives_zeitprogramm',
        'CAPPL:LOCAL.hk[0].heizgrenze_heizen',
        'CAPPL:LOCAL.hk[0].heizgrenze_absenken',
        'CAPPL:LOCAL.hk[0].heizkurve_steigung',
        'CAPPL:LOCAL.hk[0].heizkurve_fusspunkt',
        'CAPPL:LOCAL.hk[0].raumtemp_heizen',
        'CAPPL:LOCAL.hk[0].raumtemp_absenken',
        'CAPPL:LOCAL.hk[0].raumtemp_urlaub',
        'CAPPL:LOCAL.hk[0].vorlauftemp_min',
        'CAPPL:LOCAL.hk[0].vorlauftemp_max',
        'CAPPL:LOCAL.hk[0].ueberhoehung',
        'CAPPL:LOCAL.hk[1].betriebsart[1]',
        'CAPPL:LOCAL.hk[1].urlaubsprg_aktiviert',
        'CAPPL:LOCAL.hk[1].aktives_zeitprogramm',
        'CAPPL:LOCAL.hk[1].heizgrenze_heizen',
        'CAPPL:LOCAL.hk[1].heizgrenze_absenken',
        'CAPPL:LOCAL.hk[1].heizkurve_steigung',
        'CAPPL:LOCAL.hk[1].heizkurve_fusspunkt',
        'CAPPL:LOCAL.hk[1].raumtemp_heizen',
        'CAPPL:LOCAL.hk[1].raumtemp_absenken',
        'CAPPL:LOCAL.hk[1].raumtemp_urlaub',
        'CAPPL:LOCAL.hk[1].vorlauftemp_min',
        'CAPPL:LOCAL.hk[1].vorlauftemp_max',
        'CAPPL:LOCAL.hk[1].ueberhoehung',
        'CAPPL:LOCAL.ww[0].betriebsart[1]',
        'CAPPL:LOCAL.ww[0].aktives_zeitprogramm',
        'CAPPL:LOCAL.ww[0].temp_heizen',
        'CAPPL:LOCAL.ww[0].temp_absenken',
        'CAPPL:LOCAL.ww[0].hysterese',
        'CAPPL:LOCAL.ww[0].ueberhoehung',
        'CAPPL:LOCAL.ww[0].legionellen_wochentag',
        'CAPPL:FA[0].pe_kesseltemperatur_soll',
        'CAPPL:FA[0].pe_abschalttemperatur',
        'CAPPL:FA[0].pe_kesselmindestlaufzeit',
        'CAPPL:FA[0].pe_minimum_stillstandszeit',
        'CAPPL:FA[0].leistung_brennstoffkorrektur',
        'CAPPL:LOCAL.ke_temp_min',
        'CAPPL:LOCAL.ke_pumpenfreigabetemp',
    ];

    private const array PREFIXES = [
        'CAPPL:LOCAL.hk[0].' => 'Chauffage 1',
        'CAPPL:LOCAL.L_hk[0].' => 'Chauffage 1',
        'CAPPL:LOCAL.hk[1].' => 'Chauffage 2',
        'CAPPL:LOCAL.L_hk[1].' => 'Chauffage 2',
        'CAPPL:LOCAL.ww[0].' => 'ECS',
        'CAPPL:LOCAL.L_ww[0].' => 'ECS',
        'CAPPL:FA[0].' => 'Chaudière',
        'CAPPL:LOCAL.' => null,
    ];

    private const array LABELS = [
        'L_kesselstatus' => 'État',
        'L_kesseltemperatur' => 'Température',
        'L_feuerraumtemperatur' => 'Température de flamme',
        'L_brennerstarts' => 'Démarrages du brûleur',
        'L_anzahl_zuendung' => 'Allumages',
        'L_brennerlaufzeit_anzeige' => 'Heures de brûleur',
        'L_mittlere_laufzeit' => 'Durée moyenne de combustion',
        'L_fuellstand_aktuell' => 'Silo (calculé)',
        'L_aussentemperatur_ist' => 'Température extérieure',
        'L_zaehler_fehler' => 'Défauts en mémoire',
        'L_fernwartung_datum_zeit_sek' => 'Heure de la régulation',
        'vorlauftemp_ist' => 'Départ mesuré',
        'vorlauftemp_soll' => 'Consigne de départ',
        'einschaltfuehler_ist' => 'Température du ballon',
        'anlage_betriebsart' => 'Mode de l\'installation',
        'betriebsart[1]' => 'Mode',
        'legionellen_wochentag' => 'Jour du cycle légionelles',
        'urlaubsprg_aktiviert' => 'Programme vacances',
        'aktives_zeitprogramm' => 'Programme horaire actif',
        'heizgrenze_heizen' => 'Limite de chauffe confort',
        'heizgrenze_absenken' => 'Limite de chauffe réduit',
        'heizkurve_steigung' => 'Pente de la courbe de chauffe',
        'heizkurve_fusspunkt' => 'Pied de courbe',
        'raumtemp_heizen' => 'Ambiance confort',
        'raumtemp_absenken' => 'Ambiance réduit',
        'raumtemp_urlaub' => 'Ambiance vacances',
        'vorlauftemp_min' => 'Départ minimum',
        'vorlauftemp_max' => 'Départ maximum',
        'ueberhoehung' => 'Surélévation',
        'temp_heizen' => 'Température confort',
        'temp_absenken' => 'Température réduit',
        'hysterese' => 'Hystérésis',
        'pe_kesseltemperatur_soll' => 'Consigne',
        'pe_abschalttemperatur' => 'Température d\'arrêt',
        'pe_kesselmindestlaufzeit' => 'Durée minimale de marche',
        'pe_minimum_stillstandszeit' => 'Durée minimale d\'arrêt',
        'leistung_brennstoffkorrektur' => 'Correction combustible',
        'ke_temp_min' => 'Chaudière · Température minimale',
        'ke_pumpenfreigabetemp' => 'Chaudière · Libération des pompes',
    ];

    public static function label(string $name, string $touchLabel): string
    {
        foreach (self::PREFIXES as $prefix => $component) {
            if (str_starts_with($name, $prefix)) {
                $suffix = substr($name, \strlen($prefix));
                $label = self::LABELS[$suffix] ?? self::touchLabel($touchLabel, $suffix);

                return null === $component ? $label : $component.' · '.$label;
            }
        }

        return self::touchLabel($touchLabel, $name);
    }

    private static function touchLabel(string $touchLabel, string $fallback): string
    {
        $touchLabel = trim($touchLabel);

        return '' === $touchLabel || '???' === $touchLabel ? $fallback : $touchLabel;
    }
}
