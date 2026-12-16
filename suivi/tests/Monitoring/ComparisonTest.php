<?php

declare(strict_types=1);

namespace App\Tests\Monitoring;

use App\Entity\SettingChange;
use App\Monitoring\Comparison;
use App\Tests\ServiceAccess;
use App\Tests\TestFixtures;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ComparisonTest extends KernelTestCase
{
    use ServiceAccess;
    use TestFixtures;

    public function testAugerPerDegreeDaySkipsDaysWithoutOutdoorSensor(): void
    {
        self::bootKernel();
        $entityManager = self::service(EntityManagerInterface::class);
        self::recreateDatabase($entityManager);
        $settingChange = SettingChange::fromTouch(new \DateTimeImmutable('2026-10-20 10:00', new \DateTimeZone('UTC')), 'pe1_limit', 'Limite de chauffe', '16 °C', '15 °C');
        $entityManager->persist($settingChange);
        $entityManager->persist(self::completeDay('2026-10-18', 10, 1000.0, 3000.0, 96.0));
        $entityManager->persist(self::completeDay('2026-10-19', 10, 1000.0, 3000.0, null));
        $entityManager->persist(self::completeDay('2026-10-21', 10, 1000.0, 2000.0, 12.0));
        $entityManager->flush();

        $comparison = self::service(Comparison::class)->around($settingChange, 3);

        self::assertSame(2, $comparison['before']['days']);
        self::assertSame(4.0, $comparison['before']['values']['degreeDays']);
        self::assertSame(4000.0, $comparison['before']['values']['totalAuger']);
        self::assertSame(1000.0, $comparison['before']['values']['augerPerDegreeDay']);
        self::assertSame(0.5, $comparison['after']['values']['degreeDays']);
        self::assertNull($comparison['after']['values']['augerPerDegreeDay']);
    }

    public function testStartsPerPumpHourAreComputedOnThePeriodTotals(): void
    {
        self::bootKernel();
        $entityManager = self::service(EntityManagerInterface::class);
        self::recreateDatabase($entityManager);
        $settingChange = SettingChange::fromTouch(new \DateTimeImmutable('2026-10-20 10:00', new \DateTimeZone('UTC')), 'pe1_limit', 'Limite de chauffe', '16 °C', '15 °C');
        $entityManager->persist($settingChange);
        $dayRows = self::completeDay('2026-10-18', 24, 0.0, 0.0, null, 1440);
        $short = self::completeDay('2026-10-19', 2, 0.0, 0.0, null, 60);
        $withoutPumps = self::completeDay('2026-10-21', 3, 0.0, 0.0, null, 30);
        $entityManager->persist($dayRows);
        $entityManager->persist($short);
        $entityManager->persist($withoutPumps);
        $entityManager->flush();

        $comparison = self::service(Comparison::class)->around($settingChange, 3);

        self::assertSame(1.0, $dayRows->getStartsPerPumpHour());
        self::assertSame(2.0, $short->getStartsPerPumpHour());
        self::assertNull($withoutPumps->getStartsPerPumpHour());
        self::assertSame(1.04, $comparison['before']['values']['startsPerPumpHour']);
        self::assertNull($comparison['after']['values']['startsPerPumpHour']);
    }
}
