<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Reading;
use App\Tests\ServiceAccess;
use App\Tests\SignedIn;
use App\Tests\TestFixtures;
use App\Tests\Touch\SimulatedBoiler;
use App\Touch\TouchVariables;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Lock\LockFactory;

final class LiveControllerTest extends WebTestCase
{
    use ServiceAccess;
    use SignedIn;
    use TestFixtures;

    private KernelBrowser $client;

    private SimulatedBoiler $boiler;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        self::recreateDatabase(self::service(EntityManagerInterface::class));
        self::service(CacheItemPoolInterface::class)->clear();
        $this->boiler = self::service(SimulatedBoiler::class);
        self::signIn($this->client);
    }

    public function testThePageReadsTheBoilerLiveAndIsInTheMenu(): void
    {
        $this->client->request('GET', '/suivi/');
        $crawler = $this->client->clickLink('Maintenant');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Maintenant');
        self::assertSelectorTextContains('.subtitle', 'Lu sur la chaudière à');
        self::assertSelectorTextContains('nav a.active', 'Maintenant');
        $tiles = $crawler->filter('.tile')->each(static fn ($tile): array => [$tile->filter('.label')->text(), $tile->filter('.value')->text()]);
        self::assertContains(['Chaudière · État', 'Arrêt'], $tiles);
        self::assertContains(['Chaudière · Température', '76,5 °C'], $tiles);
        self::assertContains(['Chaudière · Silo (calculé)', '2 675 kg'], $tiles);
        self::assertContains(['Chaudière · Démarrages du brûleur', '47 642'], $tiles);
        self::assertContains(['Défauts en mémoire', '0'], $tiles);
        self::assertSame(1, $this->boiler->connections);
        self::assertSame('60', $crawler->filter('[data-controller="live"]')->attr('data-live-interval-value'));
    }

    public function testARecentReadIsReusedWithoutRereadingTheBoiler(): void
    {
        $this->client->request('GET', '/suivi/live');
        $this->boiler->variables['CAPPL:FA[0].L_kesseltemperatur'][0] = '800';
        $this->client->request('GET', '/suivi/live');

        self::assertSelectorTextContains('.tiles', '76,5 °C');
        self::assertSelectorTextNotContains('.tiles', '80,0 °C');
    }

    public function testAnExpiredReadReusesTheTouchSession(): void
    {
        $this->client->request('GET', '/suivi/live');
        self::service(CacheItemPoolInterface::class)->deleteItem('live_reading');
        $this->client->request('GET', '/suivi/live');

        self::assertSelectorTextContains('.subtitle', 'Lu sur la chaudière à');
        self::assertSame(1, $this->boiler->connections);
    }

    public function testWithoutBoilerResponseThePageFallsBackOnTheLastReading(): void
    {
        $_ENV['TOUCH_PASSWORD'] = 'faux';
        self::ensureKernelShutdown();
        $this->client = self::createClient();
        $this->client->disableReboot();
        self::signIn($this->client);

        try {
            $this->client->request('GET', '/suivi/live');
            self::assertResponseIsSuccessful();
            self::assertSelectorTextContains('.empty', 'aucun relevé');

            $entityManager = self::service(EntityManagerInterface::class);
            $entityManager->persist(new Reading(new \DateTimeImmutable('2026-10-31 08:00', new \DateTimeZone('UTC')), [
                TouchVariables::BOILER_TEMPERATURE => ['label' => 'Chaudière · Température', 'value' => 71.0, 'display' => '71,0 °C'],
                'CAPPL:LOCAL.hk[0].heizgrenze_heizen' => ['label' => 'Limite de chauffe', 'value' => 16.0, 'display' => '16,0 °C'],
                TouchVariables::CLOCK => ['label' => 'Horloge', 'value' => 1793433600.0, 'display' => '1 793 433 600'],
            ]));
            $entityManager->flush();

            $crawler = $this->client->request('GET', '/suivi/live');
            self::assertResponseIsSuccessful();
            self::assertSelectorTextContains('.subtitle', 'Lecture directe indisponible : dernier relevé enregistré, du 31/10/2026');
            self::assertSame(['71,0 °C'], $crawler->filter('.tile .value')->each(static fn ($value): string => $value->text()));
        } finally {
            unset($_ENV['TOUCH_PASSWORD']);
        }
    }

    public function testAFailureIsReusedWithoutQueryingTheBoilerAgain(): void
    {
        $_ENV['TOUCH_PASSWORD'] = 'faux';
        self::ensureKernelShutdown();
        $this->client = self::createClient();
        $this->client->disableReboot();
        self::signIn($this->client);
        $this->boiler = self::service(SimulatedBoiler::class);

        try {
            $this->client->request('GET', '/suivi/live');
            $this->client->request('GET', '/suivi/live');

            self::assertSelectorTextContains('.empty', 'Lecture directe indisponible');
            self::assertSame(1, $this->boiler->connections);
        } finally {
            unset($_ENV['TOUCH_PASSWORD']);
        }
    }

    public function testAResponseWithoutValueFallsBackWithoutBeingTakenAsLive(): void
    {
        $this->boiler->variables = [];

        $this->client->request('GET', '/suivi/live');

        self::assertSelectorTextContains('.empty', 'Lecture directe indisponible');
    }

    public function testWhenTheCollectHoldsTheLockThePageDoesNotWaitAndDoesNotCacheAFailure(): void
    {
        $lock = self::service(LockFactory::class)->createLock('touch');
        self::assertTrue($lock->acquire(false));

        try {
            $this->client->request('GET', '/suivi/live');
            self::assertSelectorTextContains('.empty', 'Lecture directe indisponible');
            self::assertSame(0, $this->boiler->connections);
        } finally {
            $lock->release();
        }

        $this->client->request('GET', '/suivi/live');
        self::assertSelectorTextContains('.subtitle', 'Lu sur la chaudière à');
    }
}
