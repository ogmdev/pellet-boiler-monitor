<?php

declare(strict_types=1);

namespace App\Logfile;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class LogfileParser
{
    private const array NUMERIC_COLUMNS = [
        'AT [°C]' => 'outdoor_temperature',
        'KT Ist [°C]' => 'boiler_temperature',
        'KT Soll [°C]' => 'boiler_setpoint',
        'PE1 FRT Ist[°C]' => 'flame_temperature',
        'PE1 FRT Soll[°C]' => 'flame_setpoint',
        'HK1 VL Ist[°C]' => 'flow1',
        'HK1 VL Soll[°C]' => 'flow_setpoint1',
        'HK1 RT Soll[°C]' => 'room_setpoint1',
        'HK2 VL Ist[°C]' => 'flow2',
        'HK2 VL Soll[°C]' => 'flow_setpoint2',
        'HK2 RT Soll[°C]' => 'room_setpoint2',
        'WW1 EinT Ist[°C]' => 'dhw',
        'WW1 Soll[°C]' => 'dhw_setpoint',
        'PE1 Einschublaufzeit[zs]' => 'auger',
        'PE1 Pausenzeit[zs]' => 'auger_pause',
        'PE1 Luefterdrehzahl[%]' => 'fan',
        'PE1 Saugzugdrehzahl[%]' => 'extractor',
        'PE1 Unterdruck Ist[Pa]' => 'draught',
        'PE1 Unterdruck Soll[Pa]' => 'draught_setpoint',
    ];

    private const array BOOLEAN_COLUMNS = [
        'BR' => 'burner_demand',
        'HK1 Pumpe' => 'pump1',
        'HK2 Pumpe' => 'pump2',
        'WW1 Pumpe' => 'dhw_pump',
        'Zubrp1 Pumpe' => 'charge_pump',
        'PE1 Motor TURBINE' => 'suction',
        'PE1 Motor ZUEND' => 'igniter',
    ];

    public function __construct(
        #[Autowire(env: 'TOUCH_TIMEZONE')]
        private string $timezone,
    ) {
    }

    /**
     * @return list<array<string, \DateTimeImmutable|float|int|bool|null>>
     */
    public function parse(string $content, ?\DateTimeImmutable $dayStart = null): array
    {
        $rows = preg_split('/\r\n|\n|\r/', mb_convert_encoding($content, 'UTF-8', 'ISO-8859-1')) ?: [];
        $header = null;
        $measurements = [];
        $previous = null;
        $timezone = new \DateTimeZone($this->timezone);

        foreach ($rows as $text) {
            if ('' === trim($text)) {
                continue;
            }
            $cells = array_map(static fn (?string $cell): string => trim($cell ?? ''), str_getcsv($text, ';', '"', ''));
            if (null === $header) {
                $header = array_flip($cells);
                if (!isset($header['Datum'], $header['Zeit'], $header['PE1 Status'])) {
                    throw new UnreadableLogfileException('En-tête du journal non reconnu.');
                }
                continue;
            }

            $local = \DateTimeImmutable::createFromFormat('!d.m.Y H:i:s', ($cells[$header['Datum']] ?? '').' '.($cells[$header['Zeit']] ?? ''), $timezone);
            $status = $cells[$header['PE1 Status']] ?? '';
            if (false === $local || !is_numeric($status)) {
                continue;
            }
            if ($dayStart instanceof \DateTimeImmutable && $local < $dayStart) {
                continue;
            }

            $recordedAt = $this->instant($local, $previous);
            while ([] !== $measurements && array_last($measurements)['recorded_at'] >= $recordedAt) {
                array_pop($measurements);
            }
            $previous = $recordedAt;

            $measurement = ['recorded_at' => $recordedAt, 'status' => (int) $status];
            foreach (self::NUMERIC_COLUMNS as $column => $field) {
                $measurement[$field] = $this->toFloat($cells[$header[$column] ?? -1] ?? '');
            }
            foreach (self::BOOLEAN_COLUMNS as $column => $field) {
                $measurement[$field] = ($this->toFloat($cells[$header[$column] ?? -1] ?? '') ?? 0.0) > 0;
            }
            $measurements[] = $measurement;
        }

        return $measurements;
    }

    private function instant(\DateTimeImmutable $local, ?\DateTimeImmutable $previous): \DateTimeImmutable
    {
        $utc = new \DateTimeZone('UTC');
        $localTime = $local->format('Y-m-d H:i:s');
        $candidates = [];
        foreach (['-1 hour', '+0 hour', '+1 hour'] as $offset) {
            $candidate = $local->setTimezone($utc)->modify($offset);
            if ($candidate->setTimezone($local->getTimezone())->format('Y-m-d H:i:s') === $localTime) {
                $candidates[] = $candidate;
            }
        }
        sort($candidates);

        foreach ($candidates as $candidate) {
            if (!$previous instanceof \DateTimeImmutable || $candidate > $previous) {
                return $candidate;
            }
        }

        return [] === $candidates ? $local->setTimezone($utc) : $candidates[\count($candidates) - 1];
    }

    private function toFloat(string $value): ?float
    {
        $value = str_replace(',', '.', $value);

        return is_numeric($value) ? (float) $value : null;
    }
}
