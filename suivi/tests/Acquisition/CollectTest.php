<?php

declare(strict_types=1);

namespace App\Tests\Acquisition;

use App\Repository\ReadingRepository;
use App\Scheduler\Task\Collect;
use App\Tests\HomeAutomation\InMemoryPublisher;
use App\Tests\ServiceAccess;
use App\Tests\TestFixtures;
use App\Tests\Touch\SimulatedBoiler;
use App\Touch\TouchConnectionException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Messenger\Stamp\TransportNamesStamp;
use Symfony\Component\Scheduler\Messenger\ServiceCallMessage;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface as BoilerUnreachable;

final class CollectTest extends KernelTestCase
{
    use ServiceAccess;
    use TestFixtures;

    private const string TRANSPORT = 'async';
    private const float JITTER_OF_THE_RETRY_STRATEGY = 0.1;

    private SimulatedBoiler $boiler;

    protected function setUp(): void
    {
        self::bootKernel();
        self::recreateDatabase(self::service(EntityManagerInterface::class));
        self::service(CacheItemPoolInterface::class)->clear();
        $this->boiler = self::service(SimulatedBoiler::class);
        self::service(MessageBusInterface::class)->dispatch(new ServiceCallMessage(Collect::class), [new TransportNamesStamp([self::TRANSPORT])]);
    }

    public function testReadsABoilerThatRespondsAfterTwoConnectionFailures(): void
    {
        $this->boiler->unansweredRequests = 2;

        self::consumeQueuedMessages(self::TRANSPORT);

        self::assertSame(1, self::service(ReadingRepository::class)->count());
        $this->assertRetriedAfter([30, 60]);
    }

    public function testGivesUpWhenTheBoilerStaysUnreachable(): void
    {
        $this->boiler->unansweredRequests = \PHP_INT_MAX;

        try {
            self::consumeQueuedMessages(self::TRANSPORT);
            self::fail('La collecte aurait dû échouer.');
        } catch (HandlerFailedException $failure) {
            self::assertInstanceOf(BoilerUnreachable::class, $failure->getPrevious());
            self::assertSame(0, self::service(ReadingRepository::class)->count());
            $this->assertRetriedAfter([30, 60, 120]);
            self::assertQueuedMessageCount(0, self::TRANSPORT);
        }
    }

    public function testDoesNotAskAgainABoilerThatAnswersAnError(): void
    {
        $this->boiler->rawResponse = '"ERROR"';

        try {
            self::consumeQueuedMessages(self::TRANSPORT);
            self::fail('La collecte aurait dû échouer.');
        } catch (HandlerFailedException $failure) {
            self::assertInstanceOf(TouchConnectionException::class, $failure->getPrevious());
            $this->assertRetriedAfter([]);
            self::assertQueuedMessageCount(0, self::TRANSPORT);
        }
    }

    public function testDoesNotCollectAgainWhenAStepFailsAfterTheReadingIsSaved(): void
    {
        self::service(InMemoryPublisher::class)->failure = new \InvalidArgumentException('MQTT_DSN doit avoir la forme mqtt://utilisateur:motdepasse@hote:1883.');

        try {
            self::consumeQueuedMessages(self::TRANSPORT);
            self::fail('La collecte aurait dû échouer.');
        } catch (HandlerFailedException) {
            self::assertSame(1, self::service(ReadingRepository::class)->count());
            $this->assertRetriedAfter([]);
            self::assertQueuedMessageCount(0, self::TRANSPORT);
        }
    }

    /**
     * @param list<int> $expectedSeconds
     */
    private function assertRetriedAfter(array $expectedSeconds): void
    {
        $retries = array_values(array_filter(
            self::getMessengerTransport(self::TRANSPORT)->getSent(),
            static fn (Envelope $sent): bool => $sent->last(DelayStamp::class) instanceof DelayStamp,
        ));
        self::assertCount(\count($expectedSeconds), $retries);
        foreach ($expectedSeconds as $retry => $seconds) {
            self::assertEqualsWithDelta($seconds, (int) $retries[$retry]->last(DelayStamp::class)?->getDelay() / 1000, $seconds * self::JITTER_OF_THE_RETRY_STRATEGY);
        }
    }
}
