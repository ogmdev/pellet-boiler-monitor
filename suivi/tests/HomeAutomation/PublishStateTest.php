<?php

declare(strict_types=1);

namespace App\Tests\HomeAutomation;

use App\HomeAutomation\HomeAssistantBoiler;
use App\Scheduler\Task\PublishState;
use App\Tests\ServiceAccess;
use App\Tests\Touch\SimulatedBoiler;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class PublishStateTest extends KernelTestCase
{
    use ServiceAccess;

    private SimulatedBoiler $boiler;

    private InMemoryPublisher $publisher;

    protected function setUp(): void
    {
        self::bootKernel();
        self::service(CacheItemPoolInterface::class)->clear();
        $this->boiler = self::service(SimulatedBoiler::class);
        $this->publisher = self::service(InMemoryPublisher::class);
    }

    public function testPublishesTheDiscoveryAndTheStateReadOnTheBoiler(): void
    {
        self::service(PublishState::class)();

        self::assertCount(1, $this->publisher->publications);
        $messages = $this->publisher->publications[0];
        self::assertSame([HomeAssistantBoiler::DISCOVERY_TOPIC, HomeAssistantBoiler::STATE_TOPIC], array_keys($messages));
        self::assertSame(self::service(HomeAssistantBoiler::class)->discovery(), $this->publisher->message(0, HomeAssistantBoiler::DISCOVERY_TOPIC));
        $state = $this->publisher->message(0, HomeAssistantBoiler::STATE_TOPIC);
        self::assertSame('ON', $state['reachable']);
        self::assertSame('Arrêt', $state['state']);
        self::assertSame(76.5, $state['boiler_temperature']);
        self::assertSame(12, $state['outdoor_temperature']);
        self::assertSame(47642, $state['starts']);
        self::assertSame('OFF', $state['fault']);
        self::assertNull($state['clock_offset']);
        self::assertSame(1, $this->boiler->connections);
    }

    public function testRereadsTheBoilerOnEveryPublication(): void
    {
        $publishState = self::service(PublishState::class);
        $publishState();
        $this->boiler->variables['CAPPL:FA[0].L_kesseltemperatur'][0] = '800';
        $publishState();

        $state = $this->publisher->message(1, HomeAssistantBoiler::STATE_TOPIC);
        self::assertSame(80, $state['boiler_temperature']);
    }

    public function testReportsAFailedRead(): void
    {
        $this->boiler->rawResponse = 'pas du JSON';

        self::service(PublishState::class)();

        $state = $this->publisher->message(0, HomeAssistantBoiler::STATE_TOPIC);
        self::assertSame('OFF', $state['reachable']);
        self::assertNull($state['boiler_temperature']);
    }

    public function testDoesNotReadTheBoilerWhenPublishingIsDisabled(): void
    {
        $this->publisher->enabled = false;

        self::service(PublishState::class)();

        self::assertSame([], $this->publisher->publications);
        self::assertSame(0, $this->boiler->connections);
    }
}
