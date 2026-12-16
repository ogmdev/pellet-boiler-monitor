<?php

declare(strict_types=1);

namespace App\Tests;

use App\Entity\Day;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Component\Filesystem\Filesystem;

trait TestFixtures
{
    private static function recreateDatabase(EntityManagerInterface $entityManager): void
    {
        $tool = new SchemaTool($entityManager);
        $metadata = $entityManager->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);
        new Filesystem()->remove(__DIR__.'/../var/logfiles_test');
    }

    /**
     * @param list<array{0: string, 1: int, 2?: float, 3?: float, 4?: float, 5?: bool}> $rows
     */
    private static function logfile(array $rows): string
    {
        $header = 'Datum ;Zeit ;AT [°C];KT Ist [°C];KT Soll [°C];BR ;HK1 VL Ist[°C];HK1 VL Soll[°C];HK1 RT Ist[°C];HK1 RT Soll[°C];HK1 Pumpe;HK2 VL Ist[°C];HK2 VL Soll[°C];HK2 RT Ist[°C];HK2 RT Soll[°C];HK2 Pumpe;WW1 EinT Ist[°C];WW1 AusT Ist[°C];WW1 Soll[°C];WW1 Pumpe;Zubrp1 Pumpe;PE1 KT[°C];PE1 KT_SOLL[°C];PE1 FRT Ist[°C];PE1 FRT Soll[°C];PE1 Einschublaufzeit[zs];PE1 Pausenzeit[zs];PE1 Luefterdrehzahl[%];PE1 Saugzugdrehzahl[%];PE1 Unterdruck Ist[Pa];PE1 Unterdruck Soll[Pa];PE1 Status;PE1 Motor ES;PE1 Motor RA;PE1 Motor RES1;PE1 Motor TURBINE;PE1 Motor ZUEND;PE1 Motor UW[%];PE1 Motor AV;PE1 Motor RES2;PE1 Motor MA;PE1 Motor RM;PE1 Motor SM;PE1 Res1 Temp.[°C];PE1 Res2 Temp.[°C];PE1 CAP RA;PE1 Analog1[mV];PE1 Analog2[mV];';
        $text = $header."\r\n";
        foreach ($rows as $row) {
            [$recordedAt, $status] = $row;
            [$date, $time] = explode(' ', $recordedAt);
            $boilerTemperature = $row[2] ?? 75.0;
            $dhw = str_replace('.', ',', (string) ($row[3] ?? 33.0));
            $text .= \sprintf(
                "%s;%s;12,3;%s;60,0;1;19,3;20,0;0,0;13,0;1;25,0;25,0;0,0;13,0;1;%s;%s;%s;%d;0;%s;60,0;%s;600,0;%s;10;30;89,0;70,0;%d;0;0;0;0;%d;0;0;0;0;0;0;0,0;0,0;0;0,0;0,0;\r\n",
                $date,
                $time,
                str_replace('.', ',', (string) $boilerTemperature),
                $dhw,
                $dhw,
                str_replace('.', ',', (string) ($row[4] ?? 10.0)),
                ($row[5] ?? false) ? 1 : 0,
                str_replace('.', ',', (string) $boilerTemperature),
                4 === $status ? '320,0' : '100,0',
                match ($status) {
                    2 => '50,00;20,00',
                    4 => '17,00;85,00',
                    default => '0,00;1,00',
                },
                $status,
                2 === $status ? 1 : 0,
            );
        }

        return mb_convert_encoding($text, 'ISO-8859-1', 'UTF-8');
    }

    /**
     * @return list<array{0: string, 1: int}>
     */
    private static function dayWithCycles(string $date, int $cycles): array
    {
        $rows = [];
        $minute = 0;
        $start = new \DateTimeImmutable($date.' 00:00:38');
        $sequence = [];
        for ($i = 0; $i < $cycles; ++$i) {
            $sequence = [...$sequence, ...array_fill(0, 20, 99), ...array_fill(0, 5, 2), 3, ...array_fill(0, 15, 4), ...array_fill(0, 14, 5)];
        }
        $total = 1440;
        $sequence = [...$sequence, ...array_fill(0, max(0, $total - \count($sequence)), 99)];
        foreach (\array_slice($sequence, 0, $total) as $status) {
            $rows[] = [$start->modify(\sprintf('+%d minutes', $minute++))->format('d.m.Y H:i:s'), $status];
        }

        return $rows;
    }

    /**
     * @return list<array{0: string, 1: int, 2: float, 3: float, 4: float, 5: bool}>
     */
    private static function sundayWithLegionellaRise(): array
    {
        return self::dhwDay('2026-11-01', [
            [180, 99, 76.0, 64.0, 48.0, 47.4, false, 15.0],
            [6, 2, 64.0, 63.0, 47.4, 47.3, false, 15.0],
            [1, 3, 63.5, 63.5, 47.3, 47.3, false, 15.0],
            [23, 4, 63.5, 74.0, 47.3, 47.2, false, 15.0],
            [20, 4, 74.0, 61.0, 47.2, 55.0, true, 65.0],
            [25, 4, 61.0, 70.0, 55.0, 65.2, true, 65.0],
            [15, 5, 70.0, 76.0, 65.2, 65.0, false, 65.0],
            [120, 99, 76.0, 70.0, 65.0, 64.4, false, 65.0],
            [1050, 99, 70.0, 60.0, 64.4, 52.0, false, 15.0],
        ]);
    }

    /**
     * @return list<array{0: string, 1: int, 2: float, 3: float, 4: float, 5: bool}>
     */
    private static function tuesdayWithDhwStart(): array
    {
        return self::dhwDay('2026-11-03', [
            [260, 99, 75.0, 70.0, 46.0, 44.0, false, 15.0],
            [11, 99, 70.0, 58.0, 44.0, 48.0, true, 55.0],
            [5, 2, 58.0, 57.0, 48.0, 49.0, true, 55.0],
            [1, 3, 57.0, 57.0, 49.2, 49.2, true, 55.0],
            [30, 4, 57.5, 68.0, 49.2, 55.5, true, 55.0],
            [20, 4, 68.0, 78.0, 55.5, 55.4, false, 55.0],
            [14, 5, 78.0, 78.5, 55.4, 55.4, false, 55.0],
            [59, 99, 78.5, 74.0, 55.4, 55.0, false, 55.0],
            [1040, 99, 74.0, 62.0, 55.0, 50.0, false, 15.0],
        ]);
    }

    /**
     * @return list<array{0: string, 1: int, 2: float, 3: float, 4: float, 5: bool}>
     */
    private static function fridayOctoberThirtieth(): array
    {
        return self::dhwDay('2026-10-30', [
            [255, 99, 76.0, 72.0, 29.8, 29.7, false, 10.0],
            [7, 2, 72.0, 72.0, 29.7, 29.7, false, 10.0],
            [3, 3, 72.0, 66.0, 29.7, 31.0, true, 55.0],
            [5, 4, 66.0, 59.6, 31.2, 33.4, true, 55.0],
            [6, 4, 60.0, 60.7, 33.6, 34.8, false, 55.0],
            [4, 4, 60.7, 59.3, 34.9, 35.4, true, 55.0],
            [4, 4, 59.5, 60.8, 35.6, 36.4, false, 55.0],
            [73, 4, 60.8, 72.0, 36.5, 55.0, true, 55.0],
            [7, 4, 72.0, 73.0, 55.2, 56.5, true, 50.0],
            [15, 5, 73.0, 80.0, 56.5, 56.8, false, 50.0],
            [20, 99, 80.0, 80.0, 56.8, 56.0, false, 50.0],
            [1041, 99, 80.0, 75.0, 56.0, 47.0, false, 10.0],
        ]);
    }

    /**
     * @param list<array{int, int, float, float, float, float, bool, float}> $segments
     *
     * @return list<array{0: string, 1: int, 2: float, 3: float, 4: float, 5: bool}>
     */
    private static function dhwDay(string $date, array $segments): array
    {
        $rows = [];
        $minute = 0;
        $start = new \DateTimeImmutable($date.' 00:00:38');
        foreach ($segments as [$duration, $status, $boilerStart, $boilerEnd, $dhwStart, $dhwEnd, $pump, $setpoint]) {
            for ($i = 0; $i < $duration; ++$i) {
                $share = $duration > 1 ? $i / ($duration - 1) : 0.0;
                $rows[] = [
                    $start->modify(\sprintf('+%d minutes', $minute++))->format('d.m.Y H:i:s'),
                    $status,
                    round($boilerStart + ($boilerEnd - $boilerStart) * $share, 1),
                    round($dhwStart + ($dhwEnd - $dhwStart) * $share, 1),
                    $setpoint,
                    $pump,
                ];
            }
        }

        return $rows;
    }

    private static function completeDay(string $date, int $starts, float $ignitionAuger, float $combustionAuger, ?float $degreeHours, int $pumpMinutes = 0): Day
    {
        $day = new Day(new \DateTimeImmutable($date));
        $day->update([
            'minutes' => 1440,
            'outdoorTemperatureAverage' => null,
            'outdoorTemperatureMin' => null,
            'outdoorTemperatureMax' => null,
            'boilerTemperatureAverage' => null,
            'starts' => $starts,
            'ignitionMinutes' => 0,
            'combustionMinutes' => 0,
            'burnoutMinutes' => 0,
            'circuitPumpMinutes' => $pumpMinutes,
            'dhwPumpMinutes' => 0,
            'totalAuger' => $ignitionAuger + $combustionAuger,
            'ignitionAuger' => $ignitionAuger,
            'combustionAuger' => $combustionAuger,
            'burnoutAuger' => 0.0,
            'degreeHours' => $degreeHours,
            'dhwCharges' => 0,
            'dhwStarts' => 0,
            'dhwTemperatureMin' => null,
            'dhwTemperatureMax' => null,
            'combustionDraught' => null,
            'combustionDraughtSetpoint' => null,
        ]);

        return $day;
    }
}
