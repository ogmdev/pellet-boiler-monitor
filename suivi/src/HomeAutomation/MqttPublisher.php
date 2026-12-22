<?php

declare(strict_types=1);

namespace App\HomeAutomation;

use PhpMqtt\Client\ConnectionSettings;
use PhpMqtt\Client\Exceptions\MqttClientException;
use PhpMqtt\Client\MqttClient;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class MqttPublisher implements Publisher
{
    private const string CLIENT_ID = 'pellet-boiler-monitor';
    private const int CONNECTION_SECONDS = 5;

    public function __construct(
        #[Autowire(env: 'MQTT_DSN')]
        private string $dsn,
        private LoggerInterface $logger,
    ) {
    }

    public function isEnabled(): bool
    {
        return '' !== $this->dsn;
    }

    public function publish(array $retainedMessages): void
    {
        if (!$this->isEnabled()) {
            return;
        }
        $parts = parse_url($this->dsn);
        if (false === $parts || 'mqtt' !== ($parts['scheme'] ?? null) || !isset($parts['host'])) {
            throw new \InvalidArgumentException('MQTT_DSN doit avoir la forme mqtt://utilisateur:motdepasse@hote:1883.');
        }
        $connectionSettings = new ConnectionSettings()
            ->setUsername(isset($parts['user']) ? rawurldecode($parts['user']) : null)
            ->setPassword(isset($parts['pass']) ? rawurldecode($parts['pass']) : null)
            ->setConnectTimeout(self::CONNECTION_SECONDS)
            ->setSocketTimeout(self::CONNECTION_SECONDS);
        $client = new MqttClient($parts['host'], $parts['port'] ?? 1883, self::CLIENT_ID, MqttClient::MQTT_3_1_1);

        try {
            $client->connect($connectionSettings, true);
            foreach ($retainedMessages as $topic => $content) {
                $client->publish($topic, $content, MqttClient::QOS_AT_MOST_ONCE, true);
            }
            $client->disconnect();
        } catch (MqttClientException $exception) {
            $this->logger->warning('Publication MQTT impossible : {message}', ['message' => $exception->getMessage()]);
        }
    }
}
