<?php

declare(strict_types=1);

namespace App\Scheduler\Task;

use App\Acquisition\Collector;
use App\Entity\Reading;
use App\HomeAutomation\HomeAssistantBoiler;
use App\HomeAutomation\Publisher;
use App\Monitoring\BoilerClock;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Component\Scheduler\Attribute\AsPeriodicTask;

#[AsPeriodicTask('1 hour', from: '00:07', transports: 'async')]
final readonly class Collect
{
    public function __construct(
        private Collector $collector,
        private BoilerClock $boilerClock,
        private LoggerInterface $logger,
        private Publisher $publisher,
        private HomeAssistantBoiler $homeAssistantBoiler,
    ) {
    }

    public function __invoke(): void
    {
        foreach ($this->collector->collectLogfiles() as $result) {
            $this->logger->info('Journal {result}.', ['result' => $result->describe()]);
        }
        $reading = $this->collector->takeReading();

        try {
            $this->publishSettingsAndCheckTheClock($reading);
        } catch (\Throwable $failureAfterTheSavedReading) {
            throw new UnrecoverableMessageHandlingException($failureAfterTheSavedReading->getMessage(), previous: $failureAfterTheSavedReading);
        }
    }

    private function publishSettingsAndCheckTheClock(Reading $reading): void
    {
        if ($this->publisher->isEnabled()) {
            $this->publisher->publish([
                HomeAssistantBoiler::SETTINGS_TOPIC => json_encode($this->homeAssistantBoiler->settingsState($reading), HomeAssistantBoiler::JSON_FLAGS),
            ]);
        }
        $offset = $this->boilerClock->controllerClockOffset($reading);
        if (null !== $offset && BoilerClock::isDrifted($offset)) {
            $this->logger->warning('Horloge de la chaudière en {offset}.', ['offset' => $this->boilerClock->describe($offset)]);
        }
    }
}
