<?php

declare(strict_types=1);

namespace App\Tests\HomeAutomation;

use App\HomeAutomation\HomeAssistantBoiler;
use App\Message\Collect;
use App\Tests\ServiceAccess;
use App\Tests\TestFixtures;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\MessageBusInterface;

final class PublishSettingsTest extends KernelTestCase
{
    use ServiceAccess;
    use TestFixtures;

    private InMemoryPublisher $publisher;

    protected function setUp(): void
    {
        self::bootKernel();
        self::recreateDatabase(self::service(EntityManagerInterface::class));
        self::service(CacheItemPoolInterface::class)->clear();
        $this->publisher = self::service(InMemoryPublisher::class);
    }

    public function testTheHourlyCollectPublishesTheSettingsRead(): void
    {
        self::service(MessageBusInterface::class)->dispatch(new Collect());

        self::assertCount(1, $this->publisher->publications);
        self::assertSame([HomeAssistantBoiler::SETTINGS_TOPIC], array_keys($this->publisher->publications[0]));
        $settings = $this->publisher->message(0, HomeAssistantBoiler::SETTINGS_TOPIC);
        self::assertSame(16, $settings['setting_local_hk_0_heizgrenze_heizen']);
        self::assertSame(66, $settings['setting_fa_0_pe_kesseltemperatur_soll']);
    }

    public function testTheCollectPublishesNothingWhenPublishingIsDisabled(): void
    {
        $this->publisher->enabled = false;

        self::service(MessageBusInterface::class)->dispatch(new Collect());

        self::assertSame([], $this->publisher->publications);
    }
}
