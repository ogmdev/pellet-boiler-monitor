<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Reading;
use App\Entity\SettingChange;
use App\Logfile\LogfileImporter;
use App\Tests\ServiceAccess;
use App\Tests\SignedIn;
use App\Tests\TestFixtures;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class AnalysisControllerTest extends WebTestCase
{
    use ServiceAccess;
    use SignedIn;
    use TestFixtures;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        self::recreateDatabase(self::service(EntityManagerInterface::class));
        self::signIn($this->client);
    }

    public function testTheCircuitsShowTheCurveAndASetpointStuckAtTheMinimum(): void
    {
        $entityManager = self::service(EntityManagerInterface::class);
        $values = [];
        foreach ([0 => [0.8, 27.0, 19.0, 15.0, 20.0, 55.0], 1 => [0.8, 20.0, 18.0, 15.5, 25.0, 70.0]] as $circuit => $settingChanges) {
            foreach (['heizkurve_steigung', 'heizkurve_fusspunkt', 'raumtemp_heizen', 'raumtemp_absenken', 'vorlauftemp_min', 'vorlauftemp_max'] as $rank => $name) {
                $values[\sprintf('CAPPL:LOCAL.hk[%d].%s', $circuit, $name)] = ['label' => $name, 'value' => $settingChanges[$rank], 'display' => ''];
            }
        }
        $entityManager->persist(new Reading(new \DateTimeImmutable('2026-10-19 22:00', new \DateTimeZone('UTC')), $values));
        $entityManager->flush();
        self::service(LogfileImporter::class)->import('touch_20261020.csv', self::logfile(self::dayWithCycles('2026-10-20', 4)));

        $this->client->request('GET', '/suivi/');
        $crawler = $this->client->clickLink('Circuits');

        self::assertResponseIsSuccessful();
        self::assertCount(2, $crawler->filter('canvas[data-controller="symfony--ux-chartjs--chart"]'));
        self::assertSelectorTextContains('#circuit-2 + .note', 'départ entre 25 et 70 °C');
        $floor = $crawler->filter('table')->eq(1)->filter('tbody tr td')->each(static fn ($cell): string => $cell->text());
        self::assertSame(['mar. 20/10', '12,3 °C', '24 h 00', '25,0 °C', '25,0 °C', '0,0 K', '100 %', '100 %', '0 %'], $floor);
        self::assertSame(1, $crawler->filter('table')->eq(1)->filter('td.alert')->count());

        $entityManager->persist(SettingChange::fromTouch(new \DateTimeImmutable('2026-10-21 08:07', new \DateTimeZone('UTC')), 'CAPPL:LOCAL.hk[1].vorlauftemp_min', 'Chauffage 2 · Départ minimum', '25 °C', '23 °C'));
        $entityManager->flush();
        $this->client->request('GET', '/suivi/circuits');
        self::assertSelectorTextContains('main', 'Le dernier réglage du circuit date du 21/10 10:07, après la dernière mesure importée');
    }

    public function testSchedulesFlagASlotThatChangesFromOneWeekToTheNext(): void
    {
        $importer = self::service(LogfileImporter::class);
        $importer->import('touch_20261101.csv', self::logfile(self::sundayWithLegionellaRise()));
        $importer->import('touch_20261108.csv', self::logfile($this->sundayWithLegionellaRiseOneHourEarlier('2026-11-08')));
        $importer->import('touch_20261115.csv', self::logfile($this->sundayWithLegionellaRiseOneHourEarlier('2026-11-15', 3)));

        $crawler = $this->client->request('GET', '/suivi/schedules');

        self::assertResponseIsSuccessful();
        $rows = $crawler->filter('table tbody tr')->each(static fn ($row): array => $row->filter('td')->each(static fn ($cell): string => $cell->text()));
        self::assertSame('02:33–05:33 à 65 °C, sinon 15 °C', $rows[0][3]);
        self::assertSame(['dim. 08/11', 'constante à 13 °C', 'constante à 13 °C', '02:30–05:30 à 65 °C, sinon 15 °C · changé'], $rows[1]);
        self::assertSame('03:30–06:30 à 65 °C, sinon 15 °C', $rows[2][3]);
        self::assertSame(1, $crawler->filter('td.alert')->count());
    }

    public function testWeatherAndHysteresisDoNotMakeTheScheduleLookChanged(): void
    {
        $entityManager = self::service(EntityManagerInterface::class);
        $slot = static fn (string $start, string $end, float $setpoint): array => ['start' => $start, 'end' => $end, 'setpoint' => $setpoint];
        foreach ([
            '2026-11-02' => [
                'heating1' => ['low' => 8.0, 'slots' => [$slot('07:44', '22:31', 19.0)]],
                'heating2' => ['low' => 8.0, 'slots' => [$slot('05:41', '00:00', 18.0)]],
                'dhw' => ['low' => 10.0, 'slots' => [$slot('02:30', '06:30', 48.0)]],
            ],
            '2026-11-09' => [
                'heating1' => ['low' => 8.0, 'slots' => [$slot('07:41', '22:31', 19.0), $slot('22:31', '00:00', 15.0)]],
                'heating2' => ['low' => 8.0, 'slots' => [$slot('06:41', '23:59', 18.0)]],
                'dhw' => ['low' => 10.0, 'slots' => [$slot('02:30', '06:30', 48.0)]],
            ],
        ] as $date => $slots) {
            $day = self::completeDay($date, 12, 1000.0, 5000.0, 200.0);
            $day->updateDetails([], $slots, []);
            $entityManager->persist($day);
        }
        $entityManager->flush();

        $crawler = $this->client->request('GET', '/suivi/schedules');

        self::assertSame(
            ['lun. 09/11', '07:41–22:31 à 19 °C, 22:31–00:00 à 15 °C, sinon 8 °C', '06:41–23:59 à 18 °C, sinon 8 °C · changé', '02:30–06:30 à 48 °C, sinon 10 °C'],
            $crawler->filter('table tbody tr')->first()->filter('td')->each(static fn ($cell): string => $cell->text()),
        );
    }

    public function testDhwPriorityDelayingComfortDoesNotMakeTheScheduleLookChanged(): void
    {
        $entityManager = self::service(EntityManagerInterface::class);
        $slot = static fn (string $start, string $end, float $setpoint): array => ['start' => $start, 'end' => $end, 'setpoint' => $setpoint];
        foreach ([
            '2026-11-03' => [
                'heating1' => ['low' => 8.0, 'slots' => [$slot('15:32', '22:01', 19.0)]],
                'heating2' => ['low' => 8.0, 'slots' => [$slot('06:00', '11:01', 18.0), $slot('15:42', '22:31', 18.0)]],
                'dhw' => ['low' => 10.0, 'slots' => [$slot('04:22', '06:41', 55.0)]],
            ],
            '2026-11-10' => [
                'heating1' => ['low' => 8.0, 'slots' => [$slot('16:32', '22:01', 19.0)]],
                'heating2' => ['low' => 8.0, 'slots' => [$slot('06:29', '11:01', 18.0), $slot('15:42', '22:31', 18.0)]],
                'dhw' => ['low' => 10.0, 'slots' => [$slot('04:22', '06:41', 55.0)]],
            ],
        ] as $date => $slots) {
            $day = self::completeDay($date, 12, 1000.0, 5000.0, 200.0);
            $day->updateDetails([], $slots, []);
            $entityManager->persist($day);
        }
        $entityManager->flush();

        $crawler = $this->client->request('GET', '/suivi/schedules');

        self::assertSame(
            ['mar. 10/11', '16:32–22:01 à 19 °C, sinon 8 °C · changé', '06:29–11:01 à 18 °C, 15:42–22:31 à 18 °C, sinon 8 °C', '04:22–06:41 à 55 °C, sinon 10 °C'],
            $crawler->filter('table tbody tr')->first()->filter('td')->each(static fn ($cell): string => $cell->text()),
        );
    }

    public function testAnOutageAcrossMidnightAndADayWithoutMeasurementAreFlagged(): void
    {
        $importer = self::service(LogfileImporter::class);
        $importer->import('touch_20261019.csv', self::logfile(self::dayWithCycles('2026-10-19', 2)));
        $importer->import('touch_20261021.csv', self::logfile(\array_slice(self::dayWithCycles('2026-10-21', 2), 0, 1200)));
        $importer->import('touch_20261023.csv', self::logfile(\array_slice(self::dayWithCycles('2026-10-23', 2), 300)));

        $this->client->request('GET', '/suivi/day/2026-10-21');
        self::assertSelectorTextContains('.signal', 'Mesures manquantes : 20:00–00:00 (4 h 00).');
        $this->client->request('GET', '/suivi/day/2026-10-23');
        self::assertSelectorTextContains('.signal', 'Mesures manquantes : 00:00–05:00 (5 h 00).');

        $crawler = $this->client->request('GET', '/suivi/');
        $signal = $crawler->filter('.signal')->last()->text();
        self::assertStringContainsString('21/10 20:00–00:00', $signal);
        self::assertStringContainsString('Aucune mesure le 22/10, 20/10.', $signal);
    }

    public function testAMeasurementGapAndTheDaySettingChangesAreFlagged(): void
    {
        $rows = self::dayWithCycles('2026-10-20', 4);
        array_splice($rows, 600, 100);
        self::service(LogfileImporter::class)->import('touch_20261020.csv', self::logfile($rows));
        $entityManager = self::service(EntityManagerInterface::class);
        $entityManager->persist(SettingChange::fromTouch(new \DateTimeImmutable('2026-10-20 13:07', new \DateTimeZone('UTC')), 'CAPPL:LOCAL.hk[1].vorlauftemp_min', 'Chauffage 2 · Départ minimum', '25 °C', '23 °C'));
        $entityManager->flush();

        $crawler = $this->client->request('GET', '/suivi/');
        self::assertStringContainsString('Aucune nouvelle mesure depuis', $crawler->filter('.signal')->first()->text());
        self::assertStringContainsString('20/10 10:00–11:40', $crawler->filter('.signal')->last()->text());
        $day = $crawler->filter('table tbody tr')->first()->filter('td');
        self::assertSame('1', $day->last()->text());
        $view = json_decode((string) $crawler->filter('canvas[data-controller="symfony--ux-chartjs--chart"]')->eq(1)->attr('data-symfony--ux-chartjs--chart-view-value'), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($view);
        self::assertIsArray($view['data']);
        self::assertSame(['20/10 •'], $view['data']['labels']);

        $crawler = $this->client->request('GET', '/suivi/day/2026-10-20');
        self::assertSelectorTextContains('.signal', 'Mesures manquantes : 10:00–11:40 (1 h 40).');
        self::assertSelectorTextContains('.subtitle + .signal + .note', '15:07 Chauffage 2 · Départ minimum (25 °C → 23 °C)');
        self::assertSame(['1', '1', '1', '1'], $crawler->filter('h2 + .scroll table tbody tr')->each(static fn ($row): string => $row->filter('td')->eq(2)->text()));
    }

    public function testASiloCheckGivesTheStock(): void
    {
        $this->client->request('GET', '/suivi/deliveries');
        self::assertSelectorTextContains('#stock + .empty', 'Stock inconnu');

        $this->client->clickLink('Noter un contrôle du silo');
        $this->client->submitForm('Enregistrer', ['silo_check[remainingKg]' => '1500']);
        self::assertResponseRedirects();
        $crawler = $this->client->followRedirect();

        self::assertSame('1,50 t', $crawler->filter('#stock + .tiles .tile .value')->first()->text());
        self::assertSelectorTextContains('#stock ~ .note', 'le contrôle du silo');
        $entityManager = self::service(EntityManagerInterface::class);
        $entityManager->persist(new Reading(new \DateTimeImmutable('now', new \DateTimeZone('UTC')), []));
        $entityManager->flush();
        $this->client->request('GET', '/suivi/');
        self::assertSelectorTextContains('.tiles', '1,5 t');

        $this->client->request('GET', '/suivi/deliveries');
        $this->client->submitForm('Supprimer');
        $this->client->followRedirect();
        self::assertSelectorTextContains('#stock + .empty', 'Stock inconnu');
    }

    /**
     * @return list<array{0: string, 1: int, 2: float, 3: float, 4: float, 5: bool}>
     */
    private function sundayWithLegionellaRiseOneHourEarlier(string $date, int $delay = 0): array
    {
        return self::dhwDay($date, [
            [120 + $delay, 99, 76.0, 64.0, 48.0, 47.4, false, 15.0],
            [6, 2, 64.0, 63.0, 47.4, 47.3, false, 15.0],
            [1, 3, 63.5, 63.5, 47.3, 47.3, false, 15.0],
            [23, 4, 63.5, 74.0, 47.3, 47.2, false, 15.0],
            [20, 4, 74.0, 61.0, 47.2, 55.0, true, 65.0],
            [25, 4, 61.0, 70.0, 55.0, 65.2, true, 65.0],
            [15, 5, 70.0, 76.0, 65.2, 65.0, false, 65.0],
            [120, 99, 76.0, 70.0, 65.0, 64.4, false, 65.0],
            [1110 - $delay, 99, 70.0, 60.0, 64.4, 52.0, false, 15.0],
        ]);
    }
}
