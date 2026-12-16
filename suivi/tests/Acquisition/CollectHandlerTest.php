<?php

declare(strict_types=1);

namespace App\Tests\Acquisition;

use App\Message\Collect;
use App\MessageHandler\CollectHandler;
use App\Repository\ReadingRepository;
use App\Tests\ServiceAccess;
use App\Tests\TestFixtures;
use App\Tests\Touch\SimulatedBoiler;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;

final class CollectHandlerTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use ServiceAccess;
    use TestFixtures;

    private SimulatedBoiler $boiler;

    private ClockInterface $serverClock;

    protected function setUp(): void
    {
        self::bootKernel();
        self::recreateDatabase(self::service(EntityManagerInterface::class));
        self::service(CacheItemPoolInterface::class)->clear();
        $this->boiler = self::service(SimulatedBoiler::class);
        $this->serverClock = self::mockTime();
    }

    public function testReadsABoilerThatRespondsAfterTwoConnectionFailures(): void
    {
        $start = $this->serverClock->now();
        $this->boiler->unansweredRequests = 2;

        self::service(MessageBusInterface::class)->dispatch(new Collect());

        self::assertSame(1, self::service(ReadingRepository::class)->count());
        self::assertSame(30 + 60, $this->secondsSince($start));
    }

    public function testGivesUpWhenTheBoilerStaysUnreachable(): void
    {
        $start = $this->serverClock->now();
        $this->boiler->unansweredRequests = \PHP_INT_MAX;

        try {
            self::service(MessageBusInterface::class)->dispatch(new Collect());
            self::fail('La collecte aurait dû échouer.');
        } catch (HandlerFailedException) {
            self::assertSame(0, self::service(ReadingRepository::class)->count());
            self::assertSame(array_sum(CollectHandler::SECONDS_BEFORE_RETRY), $this->secondsSince($start));
        }
    }

    private function secondsSince(\DateTimeImmutable $start): int
    {
        return $this->serverClock->now()->getTimestamp() - $start->getTimestamp();
    }
}
