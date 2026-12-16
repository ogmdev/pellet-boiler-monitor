<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Tests\ServiceAccess;
use App\Tests\SignedIn;
use App\Tests\TestFixtures;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;

final class NavigationSlotTest extends WebTestCase
{
    use ServiceAccess;
    use SignedIn;
    use TestFixtures;

    public function testALocalNavigationTemplateGetsItsLinksIntoTheMenuWithTheCurrentRoute(): void
    {
        $client = self::createClient();
        self::recreateDatabase(self::service(EntityManagerInterface::class));
        self::signIn($client, false);
        $twig = self::service(Environment::class);
        $twig->setLoader(new ChainLoader([
            new ArrayLoader(['perso/nav.html.twig' => '<a class="local-link" href="#">{{ route }}</a>']),
            $twig->getLoader(),
        ]));

        $crawler = $client->request('GET', '/suivi/deliveries');

        self::assertResponseIsSuccessful();
        self::assertSame(['Livraisons', 'app_deliveries', 'Réglages'], $crawler->filter('nav > a')->slice(6, 3)->each(static fn ($link): string => $link->text()));
    }
}
