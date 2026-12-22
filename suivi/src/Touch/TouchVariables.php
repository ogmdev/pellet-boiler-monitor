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
}
