<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Acquisition\Collector;
use App\Entity\Reading;
use App\HomeAutomation\HomeAssistantBoiler;
use App\HomeAutomation\Publisher;
use App\Message\Collect;
use App\Monitoring\BoilerClock;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface as BoilerUnreachable;

#[AsMessageHandler]
final readonly class CollectHandler
{
    public const array SECONDS_BEFORE_RETRY = [30, 60, 120];

    public function __construct(
        private Collector $collector,
        private BoilerClock $boilerClock,
        private LoggerInterface $logger,
        private Publisher $publisher,
        private ClockInterface $serverClock,
    ) {
    }

    public function __invoke(Collect $message): void
    {
        $reading = $this->collectWhenTheBoilerResponds();
        if ($this->publisher->isEnabled()) {
            $this->publisher->publish([
                HomeAssistantBoiler::SETTINGS_TOPIC => json_encode(HomeAssistantBoiler::settingsState($reading), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES),
            ]);
        }
        $offset = $this->boilerClock->controllerClockOffset($reading);
        if (null !== $offset && BoilerClock::isDrifted($offset)) {
            $this->logger->warning('Horloge de la chaudière en {offset}.', ['offset' => BoilerClock::describe($offset)]);
        }
    }

    private function collectWhenTheBoilerResponds(): Reading
    {
        foreach (self::SECONDS_BEFORE_RETRY as $wait) {
            try {
                return $this->collect();
            } catch (BoilerUnreachable $failure) {
                $this->logger->warning('Chaudière injoignable, nouvel essai dans {wait} s : {error}', ['wait' => $wait, 'error' => $failure->getMessage()]);
                $this->serverClock->sleep($wait);
            }
        }

        return $this->collect();
    }

    private function collect(): Reading
    {
        foreach ($this->collector->collectLogfiles() as $result) {
            $this->logger->info('Journal {name} : {rows} lignes{state}.', [
                'name' => $result->name,
                'rows' => $result->rows,
                'state' => $result->unchanged ? ', inchangé' : '',
            ]);
        }

        return $this->collector->takeReading();
    }
}
