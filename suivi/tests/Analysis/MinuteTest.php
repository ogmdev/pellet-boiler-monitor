<?php

declare(strict_types=1);

namespace App\Tests\Analysis;

use App\Analysis\Minute;
use PHPUnit\Framework\TestCase;

final class MinuteTest extends TestCase
{
    public function testAColumnMissingFromTheRowIsRejectedRatherThanReadAsEmpty(): void
    {
        $this->expectExceptionMessageIsOrContains('outdoor_temperature');

        Minute::fromRow(['recorded_at' => '2026-11-27 10:00:00', 'status' => 99], new \DateTimeZone('UTC'));
    }
}
