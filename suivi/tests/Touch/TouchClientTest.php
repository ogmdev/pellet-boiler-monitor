<?php

declare(strict_types=1);

namespace App\Tests\Touch;

use App\Touch\TouchClient;
use App\Touch\TouchConnectionException;
use App\Touch\TouchVariables;
use PHPUnit\Framework\TestCase;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;

final class TouchClientTest extends TestCase
{
    private SimulatedBoiler $boiler;

    private CacheItemPoolInterface $cache;

    protected function setUp(): void
    {
        $this->boiler = new SimulatedBoiler();
        $this->cache = new ArrayAdapter();
    }

    public function testTheSessionServesANewInstanceWithoutLoggingInAgain(): void
    {
        $this->client()->readVariables([TouchVariables::SILO]);
        $variables = $this->client()->readVariables([TouchVariables::SILO]);

        self::assertSame('2 675 kg', $variables[TouchVariables::SILO]->display());
        self::assertSame(1, $this->boiler->connections);
    }

    public function testAnExpiredSessionIsReplacedOnce(): void
    {
        $this->client()->readVariables([TouchVariables::SILO]);
        $this->boiler->sessionExpired = true;

        $this->client()->readVariables([TouchVariables::SILO]);
        $this->client()->readVariables([TouchVariables::SILO]);

        self::assertSame(2, $this->boiler->connections);
    }

    public function testAResponseWithoutValueIsAFailureThatForgetsTheSession(): void
    {
        $this->client()->readVariables([TouchVariables::SILO]);
        $variables = $this->boiler->variables;
        $this->boiler->variables = [];

        try {
            $this->client()->readVariables([TouchVariables::SILO]);
            self::fail('Une réponse sans valeur doit échouer.');
        } catch (TouchConnectionException) {
            $this->boiler->variables = $variables;
        }

        $this->client()->readVariables([TouchVariables::SILO]);
        self::assertSame(2, $this->boiler->connections);
    }

    public function testAnEmptyResponseIsAFailure(): void
    {
        $this->boiler->rawResponse = '[]';

        $this->expectException(TouchConnectionException::class);

        $this->client()->readVariables([TouchVariables::SILO]);
    }

    public function testAnUnreadableResponseForgetsTheSession(): void
    {
        $this->client()->readVariables([TouchVariables::SILO]);
        $this->boiler->rawResponse = '<html>connexion</html>';

        try {
            $this->client()->readVariables([TouchVariables::SILO]);
            self::fail('Une réponse illisible doit échouer.');
        } catch (\JsonException) {
            $this->boiler->rawResponse = null;
        }

        $this->client()->readVariables([TouchVariables::SILO]);
        self::assertSame(2, $this->boiler->connections);
    }

    public function testWithoutAddressTheClientNamesTheMissingVariable(): void
    {
        $client = new TouchClient(new MockHttpClient($this->boiler), $this->cache, '', 'maison', 'mot-de-passe-de-test');

        try {
            $client->readVariables([TouchVariables::SILO]);
            self::fail('A client without address must not read.');
        } catch (TouchConnectionException $exception) {
            self::assertStringContainsString('TOUCH_URL', $exception->getMessage());
        }
        self::assertSame(0, $this->boiler->connections);
    }

    private function client(): TouchClient
    {
        return new TouchClient(new MockHttpClient($this->boiler), $this->cache, 'http://chaudiere.test', 'maison', 'mot-de-passe-de-test');
    }
}
