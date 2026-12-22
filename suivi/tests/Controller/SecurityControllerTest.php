<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Delivery;
use App\Entity\SiloCheck;
use App\Repository\SiloCheckRepository;
use App\Repository\UserRepository;
use App\Tests\ServiceAccess;
use App\Tests\SignedIn;
use App\Tests\TestFixtures;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Routing\RouterInterface;

final class SecurityControllerTest extends WebTestCase
{
    use ServiceAccess;
    use SignedIn;
    use TestFixtures;

    private const string PASSWORD = 'douze-caracteres';

    private const array ROUTES_OPEN_TO_READERS = ['app_login', 'app_logout'];

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        self::recreateDatabase(self::service(EntityManagerInterface::class));
    }

    public function testAnAccountSavedByTheCommandSignsInThroughTheForm(): void
    {
        $this->assertCommandIsSuccessful(self::runCommand('app:user:save', ['username' => 'maison'], [self::PASSWORD, self::PASSWORD]));

        $this->client->request('GET', '/login');
        self::assertSelectorCount(1, 'header nav a');
        $this->client->submitForm('Se connecter', ['_username' => 'maison', '_password' => 'mauvais-mot-de-passe']);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.empty', 'Identifiants invalides.');

        $this->client->submitForm('Se connecter', ['_username' => 'maison', '_password' => self::PASSWORD]);
        self::assertResponseRedirects('/');
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('header nav form.logout', 'Se déconnecter');
    }

    public function testBehindAProxyThatStripsItsPrefixEveryUrlCarriesThatPrefix(): void
    {
        $behindTheProxy = ['HTTP_X_FORWARDED_PREFIX' => '/chauffage'];

        $this->client->request('GET', '/', server: $behindTheProxy);
        self::assertResponseRedirects('http://localhost/chauffage/login');

        $crawler = $this->client->request('GET', '/login', server: $behindTheProxy);
        self::assertResponseIsSuccessful();
        self::assertSame('/chauffage/login', $crawler->filter('form')->attr('action'));
        self::assertStringStartsWith('/chauffage/assets/', (string) $crawler->filter('link[rel="stylesheet"]')->attr('href'));
        self::assertStringContainsString('"/chauffage/assets/', $crawler->filter('script[type="importmap"]')->text());
    }

    public function testTheCommandRefusesAShortMistypedOrUntypedPassword(): void
    {
        $this->assertCommandFailed(self::runCommand('app:user:save', ['username' => 'maison'], ['court', 'court']));
        $this->assertCommandFailed(self::runCommand('app:user:save', ['username' => 'maison'], [self::PASSWORD, 'autre-mot-de-passe']));
        $this->assertCommandFailed(self::runCommand('app:user:save', ['username' => 'maison'], interactive: false));

        self::assertNull(self::service(UserRepository::class)->findByUsername('maison'));
    }

    public function testResettingAPasswordKeepsTheRoleUnlessOneIsGiven(): void
    {
        $users = self::service(UserRepository::class);
        self::runCommand('app:user:save', ['username' => 'maison-admin', '--admin' => true], [self::PASSWORD, self::PASSWORD]);

        self::runCommand('app:user:save', ['username' => 'maison-admin'], [self::PASSWORD, self::PASSWORD]);
        self::assertTrue($users->findByUsername('maison-admin')?->isAdmin());

        self::runCommand('app:user:save', ['username' => 'maison-admin', '--reader' => true], [self::PASSWORD, self::PASSWORD]);
        self::service(EntityManagerInterface::class)->clear();
        self::assertFalse($users->findByUsername('maison-admin')->isAdmin());
    }

    public function testARemovedAccountIsGone(): void
    {
        self::runCommand('app:user:save', ['username' => ' maison '], [self::PASSWORD, self::PASSWORD]);
        self::runCommand('app:user:save', ['username' => 'maison-admin', '--admin' => true], [self::PASSWORD, self::PASSWORD]);

        $this->assertCommandIsSuccessful(self::runCommand('app:user:remove', ['username' => ' maison ']));

        $users = self::service(UserRepository::class);
        self::assertNull($users->findByUsername('maison'));
        self::assertNotNull($users->findByUsername('maison-admin'));
    }

    public function testSigningOutNeedsTheFormTokenThenEndsTheSession(): void
    {
        $this->client->disableReboot();
        self::signIn($this->client, admin: false);
        $this->client->request('GET', '/');

        $this->client->request('POST', '/logout', ['_csrf_token' => 'faux']);
        self::assertResponseStatusCodeSame(403);

        $this->client->request('GET', '/');
        $this->client->submitForm('Se déconnecter');
        self::assertResponseRedirects('/login');

        $this->client->request('GET', '/');
        self::assertResponseRedirects('/login');
    }

    public function testAReaderCannotChangeAnything(): void
    {
        $entityManager = self::service(EntityManagerInterface::class);
        $entityManager->persist(new Delivery(new \DateTimeImmutable('2025-06-02'), 3000, 30000));
        $entityManager->persist(new SiloCheck(new \DateTimeImmutable('2026-12-01'), 1500));
        $entityManager->flush();
        self::signIn($this->client, admin: false);

        foreach ($this->pathsAcceptingPost() as $route => $path) {
            $this->client->request('POST', $path);

            self::assertResponseStatusCodeSame(403, $route);
        }
    }

    public function testOnlyAReaderIsToldTheFormIsReadOnlyAndCannotSaveIt(): void
    {
        self::signIn($this->client);
        $this->client->request('GET', '/deliveries/silo');
        self::assertSelectorNotExists('.empty');

        self::signIn($this->client, admin: false);
        $this->client->request('GET', '/deliveries/silo');
        self::assertSelectorTextContains('.empty', 'lecture seule');

        $this->client->submitForm('Enregistrer', ['silo_check[remainingKg]' => '1500']);

        self::assertResponseStatusCodeSame(403);
        self::assertSame([], self::service(SiloCheckRepository::class)->chronological());
    }

    public function testTheSessionCookiesStayUnderSuivi(): void
    {
        $this->assertCommandIsSuccessful(self::runCommand('app:user:save', ['username' => 'maison'], [self::PASSWORD, self::PASSWORD]));
        $this->client->request('GET', '/login');
        $this->client->submitForm('Se connecter', ['_username' => 'maison', '_password' => self::PASSWORD, '_remember_me' => true]);

        $cookies = $this->client->getResponse()->headers->getCookies();
        self::assertNotEmpty($cookies);
        foreach ($cookies as $cookie) {
            self::assertSame('/', $cookie->getPath(), $cookie->getName());
        }
    }

    /**
     * @return array<string, string>
     */
    private function pathsAcceptingPost(): array
    {
        $router = self::service(RouterInterface::class);
        $paths = [];
        foreach ($router->getRouteCollection() as $name => $route) {
            $acceptsPost = [] === $route->getMethods() || \in_array('POST', $route->getMethods(), true);
            if ($acceptsPost && str_starts_with($route->getPath(), '/') && !\in_array($name, self::ROUTES_OPEN_TO_READERS, true)) {
                /** @var list<string> $pathVariables */
                $pathVariables = $route->compile()->getPathVariables();
                $paths[$name] = $router->generate($name, array_fill_keys($pathVariables, 1));
            }
        }

        return $paths;
    }
}
