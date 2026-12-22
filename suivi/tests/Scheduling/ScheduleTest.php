<?php

declare(strict_types=1);

namespace App\Tests\Scheduling;

use App\Repository\ReadingRepository;
use App\Scheduler\Task\Collect;
use App\Scheduler\Task\PublishState;
use App\Tests\ServiceAccess;
use App\Tests\TestFixtures;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;
use Symfony\Component\Messenger\Stamp\SentStamp;
use Symfony\Component\Messenger\Transport\Receiver\ReceiverInterface;
use Symfony\Component\Scheduler\Messenger\ServiceCallMessage;

final class ScheduleTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use ServiceAccess;
    use TestFixtures;

    private const string HANDLED_BY_THE_WORKER = 'worker';

    public function testTheWorkerRunsTheMinutePublicationAndQueuesTheHourlyCollect(): void
    {
        self::bootKernel();
        $clock = self::mockTime('2026-11-28 10:06:30');
        self::recreateDatabase(self::service(EntityManagerInterface::class));
        self::service(CacheItemPoolInterface::class)->clear();
        $schedule = $this->scheduleReceiver();
        self::assertSame([], iterator_to_array($schedule->get(), false));

        $clock->sleep(60);

        self::assertEquals([PublishState::class => self::HANDLED_BY_THE_WORKER, Collect::class => 'async'], $this->destinationOfEachTaskRun($schedule));
        self::assertSame(0, self::service(ReadingRepository::class)->count());

        self::consumeQueuedMessages('async');

        self::assertSame(1, self::service(ReadingRepository::class)->count());
    }

    private function scheduleReceiver(): ReceiverInterface
    {
        $receiver = self::getContainer()->get('messenger.transport.scheduler_default');
        self::assertInstanceOf(ReceiverInterface::class, $receiver);

        return $receiver;
    }

    /**
     * @return array<string, string|null>
     */
    private function destinationOfEachTaskRun(ReceiverInterface $schedule): array
    {
        $bus = self::service(MessageBusInterface::class);
        $destinations = [];
        foreach (iterator_to_array($schedule->get(), false) as $received) {
            $envelope = $bus->dispatch($received->with(new ReceivedStamp('scheduler_default')));
            $serviceCall = $envelope->getMessage();
            self::assertInstanceOf(ServiceCallMessage::class, $serviceCall);
            $destinations[$serviceCall->getServiceId()] = $envelope->last(HandledStamp::class) instanceof HandledStamp
                ? self::HANDLED_BY_THE_WORKER
                : $envelope->last(SentStamp::class)?->getSenderAlias();
        }

        return $destinations;
    }
}
