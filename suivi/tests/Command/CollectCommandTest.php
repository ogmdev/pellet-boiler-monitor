<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Tests\ServiceAccess;
use App\Tests\TestFixtures;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class CollectCommandTest extends KernelTestCase
{
    use ServiceAccess;
    use TestFixtures;

    public function testListsEachCounterUnderItsLabel(): void
    {
        self::bootKernel();
        self::recreateDatabase(self::service(EntityManagerInterface::class));
        self::service(CacheItemPoolInterface::class)->clear();

        $result = self::runCommand('app:collect');

        $this->assertCommandIsSuccessful($result, $result->getDisplay());
        self::assertMatchesRegularExpression('/Chaudière · Température\s+76,5 °C/u', $result->getDisplay());
    }
}
