<?php

declare(strict_types=1);

namespace App\Tests\Scheduling;

use App\Message\Collect;
use App\Message\PublishState;
use App\Tests\ServiceAccess;
use App\Tests\TestFixtures;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;
use Symfony\Component\Messenger\Transport\Receiver\ReceiverInterface;

final class ScheduleTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use ServiceAccess;
    use TestFixtures;

    public function testTheWorkerHandlesTheMinutePublicationAndTheHourlyCollect(): void
    {
        self::bootKernel();
        self::recreateDatabase(self::service(EntityManagerInterface::class));
        self::service(CacheItemPoolInterface::class)->clear();
        $clock = self::mockTime('2026-11-28 10:06:30');
        $schedule = $this->scheduleReceiver();
        self::assertSame([], iterator_to_array($schedule->get(), false));

        $clock->sleep(60);

        self::assertEqualsCanonicalizing([PublishState::class, Collect::class], $this->handledMessages($schedule));
    }

    private function scheduleReceiver(): ReceiverInterface
    {
        $receiver = self::getContainer()->get('messenger.transport.scheduler_default');
        self::assertInstanceOf(ReceiverInterface::class, $receiver);

        return $receiver;
    }

    /**
     * @return list<class-string>
     */
    private function handledMessages(ReceiverInterface $schedule): array
    {
        $bus = self::service(MessageBusInterface::class);

        return array_map(
            static function (Envelope $received) use ($bus): string {
                $envelope = $bus->dispatch($received->with(new ReceivedStamp('scheduler_default')));
                self::assertNotNull($envelope->last(HandledStamp::class));

                return $envelope->getMessage()::class;
            },
            iterator_to_array($schedule->get(), false),
        );
    }
}
