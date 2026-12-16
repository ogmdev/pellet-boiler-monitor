<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Repository\SiloCheckRepository;
use App\Repository\UserRepository;
use App\Tests\ServiceAccess;
use App\Tests\SignedIn;
use App\Tests\TestFixtures;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class SecurityControllerTest extends WebTestCase
{
    use ServiceAccess;
    use SignedIn;
    use TestFixtures;

    private const string PASSWORD = 'douze-caracteres';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        self::recreateDatabase(self::service(EntityManagerInterface::class));
    }

    public function testAnAccountSavedByTheCommandSignsInThroughTheForm(): void
    {
        $this->assertCommandIsSuccessful(self::runCommand('app:user:save', ['username' => 'maison'], [self::PASSWORD, self::PASSWORD]));

        $this->client->request('GET', '/suivi/login');
        self::assertSelectorCount(1, 'header nav a');
        $this->client->submitForm('Se connecter', ['_username' => 'maison', '_password' => 'mauvais-mot-de-passe']);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.empty', 'Identifiant ou mot de passe incorrect.');

        $this->client->submitForm('Se connecter', ['_username' => 'maison', '_password' => self::PASSWORD]);
        self::assertResponseRedirects('/suivi/');
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('header nav form.logout', 'Se déconnecter');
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
        $this->client->request('GET', '/suivi/');

        $this->client->request('POST', '/suivi/logout', ['_csrf_token' => 'faux']);
        self::assertResponseStatusCodeSame(403);

        $this->client->request('GET', '/suivi/');
        $this->client->submitForm('Se déconnecter');
        self::assertResponseRedirects('/suivi/login');

        $this->client->request('GET', '/suivi/');
        self::assertResponseRedirects('/suivi/login');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function changes(): iterable
    {
        yield 'new delivery' => ['/suivi/deliveries/new'];
        yield 'delivery edit' => ['/suivi/deliveries/1/edit'];
        yield 'delivery delete' => ['/suivi/deliveries/1/delete'];
        yield 'silo check' => ['/suivi/deliveries/silo'];
        yield 'silo check delete' => ['/suivi/deliveries/silo/1/delete'];
        yield 'new setting' => ['/suivi/settings/new'];
    }

    #[DataProvider('changes')]
    public function testAReaderCannotChangeAnything(string $path): void
    {
        self::signIn($this->client, admin: false);
        $this->client->request('POST', $path);

        self::assertResponseStatusCodeSame(403);
    }

    public function testOnlyAReaderIsToldTheFormIsReadOnlyAndCannotSaveIt(): void
    {
        self::signIn($this->client);
        $this->client->request('GET', '/suivi/deliveries/silo');
        self::assertSelectorNotExists('.empty');

        self::signIn($this->client, admin: false);
        $this->client->request('GET', '/suivi/deliveries/silo');
        self::assertSelectorTextContains('.empty', 'lecture seule');

        $this->client->submitForm('Enregistrer', ['silo_check[remainingKg]' => '1500']);

        self::assertResponseStatusCodeSame(403);
        self::assertSame([], self::service(SiloCheckRepository::class)->chronological());
    }

    public function testTheSessionCookiesStayUnderSuivi(): void
    {
        $this->assertCommandIsSuccessful(self::runCommand('app:user:save', ['username' => 'maison'], [self::PASSWORD, self::PASSWORD]));
        $this->client->request('GET', '/suivi/login');
        $this->client->submitForm('Se connecter', ['_username' => 'maison', '_password' => self::PASSWORD, '_remember_me' => true]);

        $cookies = $this->client->getResponse()->headers->getCookies();
        self::assertNotEmpty($cookies);
        foreach ($cookies as $cookie) {
            self::assertSame('/suivi/', $cookie->getPath(), $cookie->getName());
        }
    }
}
