<?php

declare(strict_types=1);

namespace App\Tests\Monitoring;

use App\Analysis\Minute;
use App\Entity\Reading;
use App\Monitoring\HeatingCurve;
use PHPUnit\Framework\TestCase;

final class HeatingCurveTest extends TestCase
{
    public function testTheSetpointFollowsTheFormulaBoundedByTheMinimumAndTheMaximum(): void
    {
        $curve = HeatingCurve::from($this->reading(), 2);

        self::assertNotNull($curve);
        self::assertSame(15.0, $curve->comfortLimit);
        self::assertEqualsWithDelta(23.0, $curve->setpoint(10.0, 18.0), 0.001);
        self::assertEqualsWithDelta(28.4, $curve->setpoint(0.0, 18.0), 0.001);
        self::assertSame(40.0, $curve->setpoint(-20.0, 18.0));
        self::assertTrue($curve->isComfort(18.0));
        self::assertFalse($curve->isComfort(15.5));
        self::assertNull(HeatingCurve::from($this->reading(), 1));
    }

    public function testRequestedSetpointsAreComparedWithTheFormulaPerHour(): void
    {
        $curve = HeatingCurve::from($this->reading(), 2);
        self::assertNotNull($curve);
        $start = new \DateTimeImmutable('2026-11-14 20:00', new \DateTimeZone('UTC'));
        $measurements = [];
        foreach ([[0, 0.0, 28.4, true], [1, 0.0, 28.6, true], [2, 0.0, 28.2, true], [70, 10.0, 23.0, true], [71, 10.0, 90.0, false]] as [$minute, $outdoor, $setpoint, $pump]) {
            $measurements[] = new Minute(
                recordedAt: $start->modify(\sprintf('+%d minutes', $minute)),
                status: 99,
                outdoorTemperature: $outdoor,
                flowSetpoint2: $setpoint,
                roomSetpoint2: 18.0,
                pump2: $pump,
            );
        }

        $comparison = $curve->compare($measurements);

        self::assertSame(4, $comparison['minutes']);
        self::assertSame(0.2, $comparison['medianDeviation']);
        self::assertSame([['x' => 0.0, 'y' => 28.4, 'comfort' => true], ['x' => 10.0, 'y' => 23.0, 'comfort' => true]], $comparison['points']);
    }

    private function reading(): Reading
    {
        $values = [];
        foreach (['heizkurve_steigung' => 0.8, 'heizkurve_fusspunkt' => 20.0, 'raumtemp_heizen' => 18.0, 'raumtemp_absenken' => 15.5, 'vorlauftemp_min' => 23.0, 'vorlauftemp_max' => 40.0, 'heizgrenze_heizen' => 15.0, 'heizgrenze_absenken' => 6.0] as $name => $value) {
            $values['CAPPL:LOCAL.hk[1].'.$name] = ['label' => $name, 'value' => $value, 'display' => ''];
        }

        return new Reading(new \DateTimeImmutable('2026-11-14 19:07', new \DateTimeZone('UTC')), $values);
    }
}
