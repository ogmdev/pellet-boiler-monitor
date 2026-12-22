<?php

declare(strict_types=1);

namespace App\Scheduler\Task;

use App\Acquisition\LiveReading;
use App\Entity\Reading;
use App\HomeAutomation\HomeAssistantBoiler;
use App\HomeAutomation\Publisher;
use App\Monitoring\BoilerClock;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Scheduler\Attribute\AsPeriodicTask;

#[AsPeriodicTask('1 minute')]
final readonly class PublishState
{
    public function __construct(
        private LiveReading $liveReading,
        private BoilerClock $boilerClock,
        private Publisher $publisher,
        private ClockInterface $clock,
        private HomeAssistantBoiler $homeAssistantBoiler,
    ) {
    }

    public function __invoke(): void
    {
        if (!$this->publisher->isEnabled()) {
            return;
        }
        $reading = $this->liveReading->readWaitingForTheLock();
        $offset = $reading instanceof Reading ? $this->boilerClock->controllerClockOffset($reading) : null;
        $instant = $this->clock->withTimeZone('UTC')->now();

        $this->publisher->publish([
            HomeAssistantBoiler::DISCOVERY_TOPIC => json_encode($this->homeAssistantBoiler->discovery(), HomeAssistantBoiler::JSON_FLAGS),
            HomeAssistantBoiler::STATE_TOPIC => json_encode($this->homeAssistantBoiler->state($reading, $offset, $instant), HomeAssistantBoiler::JSON_FLAGS),
        ]);
    }
}
