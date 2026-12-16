<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Repository\DeliveryRepository;
use App\Repository\SiloCheckRepository;
use App\Tests\ServiceAccess;
use App\Tests\SignedIn;
use App\Tests\TestFixtures;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class DeliveryControllerTest extends WebTestCase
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

    public function testWithoutDeliveryThePageSaysSo(): void
    {
        $this->client->request('GET', '/suivi/');
        $this->client->clickLink('Livraisons');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.empty', 'Aucune livraison enregistrée');
    }

    public function testANewDeliveryIsDatedWithTheLocalDay(): void
    {
        $this->client->request('GET', '/suivi/deliveries/new');

        $today = new \DateTimeImmutable('now', new \DateTimeZone('Europe/Paris'))->format('Y-m-d');
        self::assertInputValueSame('delivery[date]', $today);
    }

    public function testADeliveryIsEnteredThenCountsInTheSummary(): void
    {
        $this->enter('2020-01-15', '5000', '250.50', '30', '0', 'Silo vide');
        self::assertResponseRedirects('/suivi/deliveries');
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('.flash', 'Livraison ajoutée.');
        self::assertSelectorTextContains('.empty', 'La consommation se calculera à la prochaine livraison');
        self::assertSame(
            ['15/01/2020Silo vide', '5 000 kg', '250,50 €', '30,00 €', '1 282,50 €', '0 kg'],
            $crawler->filter('table.deliveries tbody td')->each(static fn ($cell): string => $cell->text()),
        );

        $this->enter('2022-01-15', '4000', '300', '', '', '');
        $crawler = $this->client->followRedirect();

        self::assertSame(
            ['9,00 t', '2 483 €', 'au plus 2,50 t/an', '641 €/an', '300 €/t'],
            $crawler->filter('.tile .value')->each(static fn ($tile): string => $tile->text()),
        );
        self::assertSame(
            ['Du 15/01/2020 au 15/01/2022', '2,00 ans', 'au plus 5,00 t', 'au plus 2,50 t', 'au plus 6,8 kg', '1 283 €', '641 €'],
            $crawler->filter('table.periods tbody td')->each(static fn ($cell): string => $cell->text()),
        );
        self::assertCount(1, $crawler->filter('canvas[data-controller="symfony--ux-chartjs--chart"]'));
        self::assertSame('—', $crawler->filter('table.deliveries tbody tr')->first()->filter('td')->last()->text());
    }

    public function testWithoutKnownRemainderThePageAsksForIt(): void
    {
        $this->enter('2020-01-15', '5000', '250', '', '', '');
        $this->client->followRedirect();

        self::assertSelectorTextContains('.empty', 'Indiquez le reste dans le silo');
    }

    public function testAnInconsistentRemainderIsFlaggedWithoutNegativeAverage(): void
    {
        $this->enter('2020-01-15', '1000', '250', '', '0', '');
        $this->enter('2021-01-15', '3000', '250', '', '1500', '');
        $crawler = $this->client->followRedirect();

        self::assertSelectorTextContains('.empty', 'consommation négative');
        self::assertSelectorTextContains('table.periods', 'reste incohérent');
        self::assertSame('—', $crawler->filter('.tile .value')->eq(2)->text());
    }

    public function testADuplicateIsRejectedAndCountsOnce(): void
    {
        $this->enter('2020-01-15', '5000', '250', '30', '0', '');
        $this->client->followRedirect();
        $this->enter('2020-01-15', '5000', '250', '30', '0', 'Double clic');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Cette livraison est déjà enregistrée');

        $crawler = $this->client->request('GET', '/suivi/deliveries');
        self::assertCount(1, $crawler->filter('table.deliveries tbody tr'));
    }

    public function testADeliveryIsDeletedAfterConfirmation(): void
    {
        $this->enter('2020-01-15', '5000', '250', '30', '', '');
        $this->client->followRedirect();

        $this->client->clickLink('15/01/2020');
        $this->client->clickLink('Supprimer cette livraison');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.subtitle', '5 000 kg');
        self::assertCount(1, self::service(DeliveryRepository::class)->chronological());

        $this->client->submitForm('Supprimer');
        self::assertResponseRedirects('/suivi/deliveries');
        $this->client->followRedirect();

        self::assertSelectorTextContains('.flash', 'Livraison supprimée.');
        self::assertSelectorTextContains('.empty', 'Aucune livraison enregistrée');
    }

    public function testADeletionWithoutValidTokenDeletesNothing(): void
    {
        $this->enter('2020-01-15', '5000', '250', '30', '', '');
        $this->client->followRedirect();
        $id = self::service(DeliveryRepository::class)->chronological()[0]->getId();

        $this->client->request('POST', \sprintf('/suivi/deliveries/%d/delete', $id), ['_token' => 'faux']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.empty', 'La confirmation a expiré');
        self::assertCount(1, self::service(DeliveryRepository::class)->chronological());
    }

    public function testADeliveryCanBeEdited(): void
    {
        $this->enter('2020-01-15', '5000', '250', '30', '', '');
        $this->client->followRedirect();

        $this->client->clickLink('15/01/2020');
        self::assertSelectorTextContains('h1', 'Modifier la livraison');
        self::assertInputValueSame('delivery[date]', '2020-01-15');
        self::assertInputValueSame('delivery[pricePerTonneCents]', '250.00');
        $this->client->submitForm('Enregistrer', ['delivery[remainingKg]' => '0']);
        self::assertResponseRedirects('/suivi/deliveries');

        $deliveries = self::service(DeliveryRepository::class)->chronological();
        self::assertCount(1, $deliveries);
        self::assertSame(0, $deliveries[0]->getRemainingKg());
    }

    public function testAnInvalidEntryIsRejected(): void
    {
        $this->enter('2020-01-15', '-5', '250', '', '-1', '');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'La masse livrée doit être positive.');
        self::assertSelectorTextContains('body', 'Le reste ne peut pas être négatif.');
        self::assertSame([], self::service(DeliveryRepository::class)->chronological());
    }

    public function testASiloCheckIsRecordedAndStartsTheStock(): void
    {
        $timezone = $_SERVER['TOUCH_TIMEZONE'] ?? null;
        self::assertIsString($timezone);
        $today = new \DateTimeImmutable('now', new \DateTimeZone($timezone))->format('Y-m-d');
        $this->client->request('GET', '/suivi/deliveries/silo');
        $this->client->submitForm('Enregistrer', [
            'silo_check[date]' => $today,
            'silo_check[remainingKg]' => '1200',
            'silo_check[comment]' => 'Pesée du soir',
        ]);
        self::assertResponseRedirects('/suivi/deliveries#stock');

        $siloChecks = self::service(SiloCheckRepository::class)->chronological();
        self::assertCount(1, $siloChecks);
        self::assertSame($today, $siloChecks[0]->getDate()->format('Y-m-d'));
        self::assertSame(1200, $siloChecks[0]->getRemainingKg());
        self::assertSame('Pesée du soir', $siloChecks[0]->getComment());

        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'temps de vis à 1,50 g/s');
    }

    private function enter(string $date, string $mass, string $price, string $fees, string $remaining, string $comment): void
    {
        $this->client->request('GET', '/suivi/deliveries/new');
        $this->client->submitForm('Enregistrer', [
            'delivery[date]' => $date,
            'delivery[massKg]' => $mass,
            'delivery[pricePerTonneCents]' => $price,
            'delivery[feeCents]' => $fees,
            'delivery[remainingKg]' => $remaining,
            'delivery[comment]' => $comment,
        ]);
    }
}
