<?php

declare(strict_types=1);

namespace App\Tests\Acquisition;

use App\Acquisition\Collector;
use App\Entity\SettingChange;
use App\Repository\DayRepository;
use App\Repository\SettingChangeRepository;
use App\Tests\ServiceAccess;
use App\Tests\TestFixtures;
use App\Tests\Touch\SimulatedBoiler;
use App\Touch\TouchConnectionException;
use App\Touch\TouchVariables;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class CollectorTest extends KernelTestCase
{
    use ServiceAccess;
    use TestFixtures;

    private SimulatedBoiler $boiler;

    protected function setUp(): void
    {
        self::bootKernel();
        self::recreateDatabase(self::service(EntityManagerInterface::class));
        self::service(CacheItemPoolInterface::class)->clear();
        $this->boiler = self::service(SimulatedBoiler::class);
    }

    public function testReadsTheCountersWithASingleLogin(): void
    {
        $reading = $this->collector()->takeReading();

        self::assertSame('Arrêt', $reading->display(TouchVariables::BOILER_STATE));
        self::assertSame('76,5 °C', $reading->display(TouchVariables::BOILER_TEMPERATURE));
        self::assertSame('47 642', $reading->display(TouchVariables::STARTS));
        self::assertSame('2 675 kg', $reading->display(TouchVariables::SILO));
        self::assertSame(1, $this->boiler->connections);
    }

    public function testDetectsASettingChangedOnTheBoiler(): void
    {
        $this->collector()->takeReading();
        $this->boiler->variables['CAPPL:LOCAL.hk[0].heizgrenze_heizen'][0] = '150';
        $this->collector()->takeReading();

        $settingChanges = self::service(SettingChangeRepository::class)->mostRecent();
        self::assertCount(1, $settingChanges);
        self::assertSame('Chauffage 1 · Limite de chauffe confort', $settingChanges[0]->getLabel());
        self::assertSame('16,0 °C', $settingChanges[0]->getOldValue());
        self::assertSame('15,0 °C', $settingChanges[0]->getNewValue());
        self::assertSame(SettingChange::SOURCE_TOUCH, $settingChanges[0]->getSource());
    }

    public function testTheSameValueWithAnotherUnitTextIsNotASettingChange(): void
    {
        $this->collector()->takeReading();
        $this->boiler->variables['CAPPL:LOCAL.hk[0].heizgrenze_heizen'][3] = 'degrés';
        $this->collector()->takeReading();

        self::assertSame([], self::service(SettingChangeRepository::class)->mostRecent());
    }

    public function testASettingTheBoilerDidNotAnswerBeforeIsNotASettingChange(): void
    {
        $setpoint = $this->boiler->variables['CAPPL:FA[0].pe_kesseltemperatur_soll'];
        unset($this->boiler->variables['CAPPL:FA[0].pe_kesseltemperatur_soll']);
        $this->collector()->takeReading();
        $this->boiler->variables['CAPPL:FA[0].pe_kesseltemperatur_soll'] = $setpoint;
        $this->collector()->takeReading();

        self::assertSame([], self::service(SettingChangeRepository::class)->mostRecent());
    }

    public function testLogsInAgainWhenTheSessionHasExpired(): void
    {
        $this->collector()->takeReading();
        $this->boiler->sessionExpired = true;
        $this->collector()->takeReading();

        self::assertSame(2, $this->boiler->connections);
    }

    public function testImportsAvailableLogfilesAndSkipsAlreadyImportedOnes(): void
    {
        $yesterday = new \DateTimeImmutable('yesterday', new \DateTimeZone('Europe/Paris'));
        $name = 'touch_'.$yesterday->format('Ymd').'.csv';
        $this->boiler->logfiles[$name] = self::logfile(self::dayWithCycles($yesterday->format('Y-m-d'), 3));

        $first = $this->collector()->collectLogfiles();
        $second = $this->collector()->collectLogfiles();

        self::assertCount(1, $first);
        self::assertSame(1440, $first[0]->rows);
        self::assertFalse($first[0]->unchanged);
        self::assertTrue($second[0]->unchanged);
        $day = self::service(DayRepository::class)->find($yesterday->format('Y-m-d'));
        self::assertNotNull($day);
        self::assertSame(3, $day->getStarts());
        self::assertSame(45, $day->getCombustionMinutes());
        self::assertFileExists(\dirname(__DIR__, 2).'/var/logfiles_test/'.$name);
    }

    public function testReportsRejectedCredentials(): void
    {
        $_ENV['TOUCH_PASSWORD'] = 'faux';
        self::ensureKernelShutdown();
        self::bootKernel();

        try {
            $this->expectException(TouchConnectionException::class);
            $this->collector()->takeReading();
        } finally {
            unset($_ENV['TOUCH_PASSWORD']);
        }
    }

    private function collector(): Collector
    {
        return self::service(Collector::class);
    }
}
