<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Reading;
use App\Entity\SettingChange;
use App\Logfile\LogfileImporter;
use App\Repository\MeasurementRepository;
use App\Repository\SettingChangeRepository;
use App\Tests\ServiceAccess;
use App\Tests\SignedIn;
use App\Tests\TestFixtures;
use App\Touch\ReadValue;
use App\Touch\TouchVariables;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;

final class MonitoringControllerTest extends WebTestCase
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

    public function testTheDashboardWithoutDataExplainsWhatToDo(): void
    {
        $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.empty', 'Aucun journal importé');
    }

    public function testAQuoteInTheProxyPrefixStaysInsideTheLinkOfTheEmptySettingsNote(): void
    {
        $crawler = $this->client->request('GET', '/', server: ['HTTP_X_FORWARDED_PREFIX' => '/x"y']);

        self::assertResponseIsSuccessful();
        self::assertSame('/x"y/settings/new', $crawler->selectLink('ajoutez-en un')->attr('href'));
    }

    public function testACounterAtZeroShowsZeroOnTheDashboard(): void
    {
        $entityManager = self::service(EntityManagerInterface::class);
        $entityManager->persist(new Reading(new \DateTimeImmutable('2026-10-31 08:00', new \DateTimeZone('UTC')), [
            TouchVariables::FAULTS => new ReadValue(0.0),
        ]));
        $entityManager->flush();

        $crawler = $this->client->request('GET', '/');

        self::assertSame(['—', '—', '—', '—', '—', '0'], $crawler->filter('.tile .value')->each(static fn ($value): string => $value->text()));
    }

    public function testTheDashboardAndTheDayShowTheCycles(): void
    {
        $importer = self::service(LogfileImporter::class);
        $importer->import('touch_20261020.csv', self::logfile(self::dayWithCycles('2026-10-20', 4)));

        $crawler = $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertCount(7, $crawler->filter('canvas[data-controller="symfony--ux-chartjs--chart"]'));
        self::assertSelectorTextContains('table tbody tr td a', '20/10');
        self::assertSame('4', trim($crawler->filter('table tbody tr td')->eq(2)->text()));

        $crawler = $this->client->clickLink('mar. 20/10');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Journée du 20/10/2026');
        self::assertCount(4, $crawler->filter('h2 + .scroll table tbody tr'));
        self::assertGreaterThan(0, $crawler->filter('svg.timeline rect')->count());
        self::assertCount(3, $crawler->filter('canvas[data-controller="symfony--ux-chartjs--chart"]'));
        self::assertSame(
            ['1 457 s', '857 s · 59 %', '214 / 150 s', '5,7', '256 s', '89 / 70 Pa'],
            $crawler->filter('.tile .value')->each(static fn ($tile): string => $tile->text()),
        );
    }

    public function testHotWaterIsTrackedPerDayPerChargeAndBeforeAfter(): void
    {
        $importer = self::service(LogfileImporter::class);
        $importer->import('touch_20261101.csv', self::logfile(self::sundayWithLegionellaRise()));
        $importer->import('touch_20261103.csv', self::logfile(self::tuesdayWithDhwStart()));

        $crawler = $this->client->request('GET', '/');
        $crawler = $this->client->clickLink('Eau chaude');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.subtitle + .note', 'Dernière montée à 65,1 °C le dimanche 01/11.');
        self::assertSelectorTextContains('.subtitle + .note + .note', '65,1 °C atteints à 04:14, 65,2 °C au plus haut ; la plage finissant à 06:30, il restait 136 min de marge.');
        self::assertSelectorTextContains('.subtitle + .note + .note', 'Ballon à 60 °C ou plus pendant 525 min.');
        $days = $crawler->filter('table tbody tr')->each(static fn ($row): array => $row->filter('td')->each(static fn ($cell): string => $cell->text()));
        self::assertSame([
            ['mar. 03/11', '1', '47 min', '44,0 °C', '55,5 °C', '1', '1', ''],
            ['dim. 01/11', '1', '45 min', '47,2 °C', '65,2 °C', '0', '1', 'atteints'],
        ], $days);

        $crawler = $this->client->clickLink('mar. 03/11');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#dhw + .subtitle', '1 démarrage dû à l\'eau chaude');
        self::assertSame(
            ['04:20', '04:20 → 05:06', '47 min', '44,0 → 55,5 °C', '70,0 → 57,0 °C', 'Arrêt', 'Démarrage provoqué'],
            $crawler->filter('table.charges tbody tr td')->each(static fn ($cell): string => $cell->text()),
        );

        $crawler = $this->client->request('GET', '/day/2026-11-01');
        self::assertSelectorTextContains('#dhw + .subtitle', '65,1 °C atteints pour les légionelles');
        self::assertSame('Pendant un cycle', $crawler->filter('table.charges tbody tr td')->last()->text());

        $entityManager = self::service(EntityManagerInterface::class);
        $settingChange = SettingChange::fromTouch(new \DateTimeImmutable('2026-11-02 10:00', new \DateTimeZone('UTC')), 'CAPPL:LOCAL.ww[0].temp_heizen', 'ECS · Température confort', '50 °C', '55 °C');
        $entityManager->persist($settingChange);
        $entityManager->flush();
        $crawler = $this->client->request('GET', '/settings/'.$settingChange->getId().'/3');
        $rows = [];
        foreach ($crawler->filter('table tbody tr') as $row) {
            $cells = array_values(array_map(static fn (\DOMNode $cell): string => trim($cell->textContent), iterator_to_array($row->childNodes)));
            $cells = array_values(array_filter($cells, static fn (string $text): bool => '' !== $text));
            $rows[$cells[0]] = \array_slice($cells, 1);
        }
        self::assertSame(['1,0', '1,0', '0,0'], $rows['Charges d\'eau chaude par jour']);
        self::assertSame(['45 min', '47 min', '+2 min'], $rows['Pompe d\'eau chaude par jour']);
        self::assertSame(['0,0', '1,0', '+1,0'], $rows['Démarrages dus à l\'eau chaude par jour']);

        $importer->import('touch_20261110.csv', self::logfile(self::dayWithCycles('2026-11-10', 1)));
        $this->client->request('GET', '/dhw');
        self::assertSelectorTextContains('.subtitle + .note', 'Plus d\'une semaine sans cycle légionelles.');
    }

    public function testTheChosenThemeIsAppliedFromThePageRender(): void
    {
        $crawler = $this->client->request('GET', '/');
        self::assertNull($crawler->filter('html')->attr('data-theme'));
        self::assertSame('auto', $crawler->filter('input[name="theme"][checked]')->attr('value'));

        $this->client->getCookieJar()->set(new Cookie('theme', 'dark'));
        $crawler = $this->client->request('GET', '/');
        self::assertSame('dark', $crawler->filter('html')->attr('data-theme'));
        self::assertSame(['dark'], $crawler->filter('input[name="theme"][checked]')->extract(['value']));

        $this->client->getCookieJar()->set(new Cookie('theme', '"><script>'));
        $crawler = $this->client->request('GET', '/');
        self::assertNull($crawler->filter('html')->attr('data-theme'));
    }

    public function testTheDashboardShowsTheWriteDelayAndFlagsADriftedClock(): void
    {
        self::service(LogfileImporter::class)->import('touch_20261020.csv', self::logfile(self::dayWithCycles('2026-10-20', 2)));
        $lastMeasurement = self::service(MeasurementRepository::class)->lastRecordedAt();
        self::assertNotNull($lastMeasurement);
        $entityManager = self::service(EntityManagerInterface::class);

        $entityManager->persist($this->reading($lastMeasurement->modify('+85 minutes'), 30));
        $entityManager->flush();
        $this->client->request('GET', '/');
        self::assertSelectorTextContains('.subtitle', '85 min avant le relevé');
        self::assertSelectorNotExists('.clock');

        $entityManager->persist($this->reading($lastMeasurement->modify('+86 minutes'), -7200));
        $entityManager->flush();
        $this->client->request('GET', '/');
        self::assertSelectorTextContains('.clock', 'avance de 120 min');
    }

    private function reading(\DateTimeImmutable $recordedAt, int $boilerDelay): Reading
    {
        $time = $recordedAt->getTimestamp() + new \DateTimeZone('Europe/Paris')->getOffset($recordedAt) - $boilerDelay;

        return new Reading($recordedAt, [TouchVariables::CLOCK => new ReadValue((float) $time)]);
    }

    public function testAugerPerStartReadsWithFrenchSeparators(): void
    {
        $entityManager = self::service(EntityManagerInterface::class);
        $entityManager->persist(self::completeDay('2026-01-15', 1, 80.0, 1500.0, 360.0));
        $entityManager->flush();

        $crawler = $this->client->request('GET', '/day/2026-01-15');

        self::assertResponseIsSuccessful();
        self::assertSame('80 / 1 500 s', $crawler->filter('.tile .value')->eq(2)->text());
    }

    public function testADayWithoutMeasurementResponds404(): void
    {
        $this->client->request('GET', '/day/2026-01-01');

        self::assertResponseStatusCodeSame(404);
    }

    public function testAnEnteredSettingChangeIsComparedWithTheSurroundingDays(): void
    {
        $importer = self::service(LogfileImporter::class);
        $importer->import('touch_20261019.csv', self::logfile(self::dayWithCycles('2026-10-19', 10)));
        $importer->import('touch_20261021.csv', self::logfile(self::dayWithCycles('2026-10-21', 4)));

        $this->client->request('GET', '/settings/new');
        $this->client->submitForm('Enregistrer', [
            'setting_change[effectiveAt]' => '2026-10-20T09:30',
            'setting_change[label]' => 'Chauffage 1 · limite de chauffe confort',
            'setting_change[oldValue]' => '16 °C',
            'setting_change[newValue]' => '15 °C',
        ]);
        self::assertResponseRedirects();

        $settingChange = self::service(SettingChangeRepository::class)->mostRecent()[0];
        self::assertSame(SettingChange::SOURCE_MANUAL, $settingChange->getSource());
        self::assertSame('2026-10-20 07:30', $settingChange->getEffectiveAt()->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i'));

        $crawler = $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        $starts = $crawler->filter('table tbody tr')->eq(1)->filter('td');
        self::assertSame('Démarrages par jour', $starts->eq(0)->text());
        self::assertSame('10,0', $starts->eq(1)->text());
        self::assertSame('4,0', $starts->eq(2)->text());
        self::assertSame('-6,0', $starts->eq(3)->text());

        $rows = [];
        foreach ($crawler->filter('table tbody tr') as $row) {
            $cells = array_map(static fn (\DOMNode $cell): string => trim($cell->textContent), iterator_to_array($row->childNodes));
            $cells = array_values(array_filter($cells, static fn (string $text): bool => '' !== $text));
            $rows[$cells[0]] = \array_slice($cells, 1);
        }
        self::assertSame(['5,7 DJ', '5,7 DJ', '0,0 DJ'], $rows['Degrés-jours par jour (base 18 °C)']);
        self::assertSame(['3 643 s', '1 457 s', '-2 186 s'], $rows['Vis par jour']);
        self::assertSame(['59 %', '59 %'], \array_slice($rows['Part de l\'allumage dans la vis'], 0, 2));
        self::assertSame(['214 s', '214 s'], \array_slice($rows['Vis d\'allumage par démarrage'], 0, 2));
        self::assertSame(['639 s/DJ', '256 s/DJ', '-383 s/DJ'], $rows['Vis par degré-jour']);
    }
}
