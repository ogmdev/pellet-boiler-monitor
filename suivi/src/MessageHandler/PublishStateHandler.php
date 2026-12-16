<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Acquisition\LiveReading;
use App\Entity\Reading;
use App\HomeAutomation\HomeAssistantBoiler;
use App\HomeAutomation\Publisher;
use App\Message\PublishState;
use App\Monitoring\BoilerClock;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class PublishStateHandler
{
    private const int JSON_OPTIONS = \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES;

    public function __construct(
        private LiveReading $liveReading,
        private BoilerClock $boilerClock,
        private Publisher $publisher,
    ) {
    }

    public function __invoke(PublishState $message): void
    {
        if (!$this->publisher->isEnabled()) {
            return;
        }
        $reading = $this->liveReading->readWaitingForTheLock();
        $offset = $reading instanceof Reading ? $this->boilerClock->controllerClockOffset($reading) : null;
        $instant = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

        $this->publisher->publish([
            HomeAssistantBoiler::DISCOVERY_TOPIC => json_encode(HomeAssistantBoiler::discovery(), self::JSON_OPTIONS),
            HomeAssistantBoiler::STATE_TOPIC => json_encode(HomeAssistantBoiler::state($reading, $offset, $instant), self::JSON_OPTIONS),
        ]);
    }
}
