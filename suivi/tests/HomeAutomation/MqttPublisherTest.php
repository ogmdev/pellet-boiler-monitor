<?php

declare(strict_types=1);

namespace App\Tests\HomeAutomation;

use App\HomeAutomation\MqttPublisher;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\TestCase;

final class MqttPublisherTest extends TestCase
{
    public function testWithoutDsnPublishingIsDisabled(): void
    {
        $logfile = new TestHandler();
        $publisher = new MqttPublisher('', new Logger('test', [$logfile]));

        $publisher->publish(['heating/state' => '{}']);

        self::assertFalse($publisher->isEnabled());
        self::assertSame([], $logfile->getRecords());
    }

    public function testRejectsADsnThatIsNotMqtt(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new MqttPublisher('http://mosquitto:1883', new Logger('test'))->publish(['heating/state' => '{}']);
    }

    public function testAnUnreachableBrokerIsLoggedWithoutStoppingTheWorker(): void
    {
        $logfile = new TestHandler();
        $publisher = new MqttPublisher('mqtt://suivi:secret@127.0.0.1:1', new Logger('test', [$logfile]));

        $publisher->publish(['heating/state' => '{}']);

        self::assertTrue($publisher->isEnabled());
        self::assertTrue($logfile->hasWarningThatContains('Publication MQTT impossible'));
    }
}
